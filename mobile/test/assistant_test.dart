/// The assistant, as the phone reads it and as it draws it.
///
/// An answer is not text. It arrives as blocks from a closed vocabulary, and the only
/// numbers on screen are the ones the engine measured and wrote. So what is worth testing
/// is the contract rather than the prose: that a block type this build does not know is
/// dropped instead of guessed at, that a shortened table says five of how many, that a
/// refusal reads as a refusal, that a stored turn keeps the lookups and the model behind it,
/// and that an assistant the owner has not switched on says what is missing and will not let
/// a question be typed into the void.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/assistant.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/assistant_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/answer_offer.dart';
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

class _AssistantClient extends http.BaseClient {
  _AssistantClient({
    this.status = 'ai-status-en',
    this.locale = 'en',
    this.conversationStatus = 200,
    this.askStatus = 200,
  });

  /// What `/ai/conversations/5` and `/ai/conversations/ask` answer, so the screen can be
  /// asked what it says to a reader whose conversation has been withheld, a reader with no
  /// connection, and a reader who has asked too often.
  int conversationStatus;
  int askStatus;

  /// Which recorded answer `/ai/status` gives, so one screen can be asked both as an owner
  /// who has configured the assistant and as one who has not.
  final String status;
  final String locale;
  final List<Uri> asked = [];
  final List<String> posted = [];
  final List<Uri> deleted = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');
    if (request is http.Request && request.method == 'POST') posted.add(request.body);
    if (request.method == 'DELETE') deleted.add(request.url);

    if (path == '/ai/conversations/5' && conversationStatus != 200) {
      return _refusal(request, conversationStatus);
    }
    if (path == '/ai/conversations/ask' && askStatus != 200) {
      return _refusal(request, askStatus);
    }

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/ai/status' => status,
      '/ai/conversations' => 'ai-conversations-$locale',
      '/ai/conversations/5' => 'ai-conversation-$locale',
      _ => null,
    };

    final body = name == null || !File('../tools/screens/fixtures/$name.json').existsSync()
        ? {'data': <dynamic>[], 'meta': <String, dynamic>{}}
        : _fixture(name);

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      200,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }

  /// Status 0 is this client's own code for a request that never reached the server, so a
  /// dead connection is a dropped socket rather than a status: `openDownload` and `_raw`
  /// both turn a transport failure into ApiException(status: 0).
  Future<http.StreamedResponse> _refusal(http.BaseRequest request, int status) async {
    if (status == 0) throw const SocketException('no route to host');

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode({'error': 'refused', 'message': 'Refused.'}))),
      status,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}

List<ChatMessage> _turns(String fixture) => (_fixture(fixture)['data']['messages'] as List)
    .map((node) => ChatMessage.from((node as Map).cast<String, dynamic>()))
    .toList();

void main() {
  group('AnswerBlock', () {
    test('a type this build does not know is dropped, and the rest still arrive', () {
      final message = ChatMessage.from({
        'id': 7,
        'role': 'assistant',
        'state': 'answered',
        'blocks': [
          {'type': 'paragraph', 'text': 'Measured.'},
          {'type': 'chart', 'spec': 'anything at all'},
          {'type': 'note', 'text': 'Synced two hours ago.', 'tone': 'warning'},
          'not even a map',
        ],
      });

      // An older app meeting a newer server shows less than it could and never nonsense.
      expect(message.blocks.map((b) => b.type), ['paragraph', 'note']);
      expect(message.blocks.last.tone, 'warning');
      expect(AnswerBlock.vocabulary, contains('table'));
      expect(AnswerBlock.from({'type': 'chart'}), isNull);
      expect(AnswerBlock.from('a string'), isNull);
    });

    test('a table says how many rows there are, not merely that there are more', () {
      final table = _turns('ai-conversation-en')
          .expand((turn) => turn.blocks)
          .firstWhere((block) => block.type == 'table');

      expect(table.columns.map((c) => c.key), ['customer', 'revenue', 'order_count']);
      expect(table.columns.first.kind, 'dimension');
      expect(table.columns[1].kind, 'metric');
      expect(table.rows, hasLength(5));
      expect(table.totalRows, 76);
      expect(table.truncated, isTrue);

      // Cells stay strings: the engine formatted them, and a double here would re-round a
      // figure the backend took care over.
      expect(table.rows.first['revenue'], contains('KWD'));
    });

    test('a report block carries the offers the server attached to it', () {
      final report = AnswerBlock.from({
        'type': 'report',
        'key': 'sales_by_customer',
        'label': 'Sales by customer',
        'label_ar': 'المبيعات حسب العميل',
        'category': 'sales',
        'kind': 'analysis',
        'href': '/reports?report=sales_by_customer',
        'formats': ['csv', 'xlsx', 'pdf'],
        'can_export': true,
        'can_save': true,
        'methodology': 'Grouped by the commercial partner.',
        'methodology_ar': 'مُجمّعة حسب الشريك التجاري.',
        'parameters': {
          'range': {'preset': 'last_30_days', 'start': '2026-11-16', 'end': '2026-12-16'},
        },
      })!;

      expect(report.report, isNotNull);
      expect(report.report!.key, 'sales_by_customer');
      expect(report.report!.formats, ['csv', 'xlsx', 'pdf']);
      expect(report.report!.canExport, isTrue);
      // The period the report ran under, so an export covers the figures the answer describes
      // rather than whatever the reader's filters say now.
      expect(report.report!.rangePreset, 'last_30_days');
      expect(report.report!.rangeStart, '2026-11-16');
    });

    test('a report block with no key is not drawn at all', () {
      // Only the server puts a key here. A block without one came from somewhere else, and a
      // card with no report behind it would offer buttons that open nothing.
      final empty = AnswerBlock.from({'type': 'report', 'label': 'Something'})!;

      expect(empty.report, isNull);
    });

    test('a whole table is not a shortened one', () {
      final table = AnswerBlock.from({
        'type': 'table',
        'columns': [
          {'key': 'customer', 'label': 'Customer', 'kind': 'dimension'},
        ],
        'rows': [
          {'customer': 'One'},
          {'customer': 'Two'},
        ],
        'total_rows': 2,
      })!;

      expect(table.truncated, isFalse);
    });

    test('a figures block keeps its labels, a list block keeps its lines', () {
      final figures = _turns('ai-conversation-en')
          .expand((turn) => turn.blocks)
          .firstWhere((block) => block.type == 'figures');

      expect(figures.figures.map((f) => f.label), ['Revenue', 'Orders']);
      expect(figures.figures.first.value, '1,874,083.311 KWD');
      // Items of a figures block are pairs, not lines: it must not also read as a list.
      expect(figures.items, isEmpty);

      final list = AnswerBlock.from({
        'type': 'list',
        'items': ['First.', 'Second.'],
      })!;
      expect(list.items, ['First.', 'Second.']);
      expect(list.figures, isEmpty);
    });

    test('a refusal is a state, not a sentence to be read for one', () {
      final refused = ChatMessage.from({
        'id': 9,
        'role': 'assistant',
        'state': 'refused',
        'blocks': [
          {'type': 'paragraph', 'text': 'I cannot run SQL.'},
        ],
        'tool_calls': 1,
        'model': 'Capture model',
      });

      expect(refused.refused, isTrue);
      expect(refused.isUser, isFalse);
      expect(refused.toolCalls, 1);
      expect(refused.model, 'Capture model');
    });

    test('a stored turn keeps what produced it', () {
      final turns = _turns('ai-conversation-en');

      expect(turns.first.isUser, isTrue);
      expect(turns.first.content, isNotEmpty);

      final answered = turns.firstWhere((turn) => !turn.isUser);
      expect(answered.state, 'answered');
      // The reader's own words belong to the user turn; an answer carries blocks instead.
      expect(answered.content, isEmpty);
      expect(answered.toolCalls, greaterThan(0));
    });
  });

  group('Conversation', () {
    test('reads the summary a list is drawn from', () {
      final rows = (_fixture('ai-conversations-en')['data'] as List)
          .map((node) => Conversation.from((node as Map).cast<String, dynamic>()))
          .toList();

      expect(rows, isNotEmpty);
      expect(rows.first.id, 5);
      expect(rows.first.title, isNotEmpty);
      expect(rows.first.messageCount, 4);
      expect(rows.first.lastMessageAt, isNotNull);
      expect(rows.first.lastMessageAt!.isUtc, isTrue);
      // A summary carries no turns; the thread is fetched when it is opened.
      expect(rows.first.messages, isEmpty);
    });

    test('a withheld title is not an absent one', () {
      // The server sends the title as null and sets the flag when the question it was taken
      // from covers a company the reader has lost. Rendering that as "Untitled" would tell
      // them the conversation was never named, which is a different and untrue thing.
      final withheld = Conversation.from(const {
        'id': 9,
        'title': null,
        'title_withheld': true,
        'message_count': 2,
      });

      expect(withheld.title, isEmpty);
      expect(withheld.titleWithheld, isTrue);

      final ordinary = Conversation.from(const {
        'id': 10,
        'title': 'Why did margin drop?',
        'title_withheld': false,
        'message_count': 2,
      });

      expect(ordinary.titleWithheld, isFalse);

      // An older server that sends neither field must not read as withheld.
      expect(Conversation.from(const {'id': 11, 'title': 'Anything'}).titleWithheld, isFalse);
    });

    test('turns hidden by a permission taken away are counted, not quietly dropped', () {
      final conversation = Conversation.from(
        (_fixture('ai-conversation-en')['data'] as Map).cast<String, dynamic>(),
        withheld: 3,
      );

      expect(conversation.messages, isNotEmpty);
      expect(conversation.withheld, 3);
    });
  });

  group('AssistantStatus', () {
    test('an assistant nobody has configured says what is missing', () {
      final status = AssistantStatus.from(_fixture('ai-status-fresh'));

      expect(status.ready, isFalse);
      expect(status.blockers, hasLength(4));
      expect(status.blockers.first, contains('gateway address'));
      expect(status.privacy, contains('Protected mode'));
    });

    test('a configured assistant is ready and has nothing to report', () {
      final status = AssistantStatus.from(_fixture('ai-status-en'));

      expect(status.ready, isTrue);
      expect(status.blockers, isEmpty);
    });

    test('an unknown status is off rather than assumed on', () {
      expect(AssistantStatus.unknown.ready, isFalse);
      expect(AssistantStatus.from(const {}).ready, isFalse);
    });
  });

  group('the screens', () {
    late AuthController auth;
    late FiltersController filters;
    late _AssistantClient client;

    Future<void> start({String status = 'ai-status-en', String locale = 'en'}) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _AssistantClient(status: status, locale: locale);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, Widget screen, {String locale = 'en'}) async {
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
          home: screen,
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('the list shows what was asked before', (tester) async {
      await start();
      await open(tester, AssistantScreen(auth: auth, filters: filters));

      expect(find.text('Assistant'), findsOneWidget);
      expect(
        find.text('Which customers brought in the most revenue in the last 90 days?'),
        findsWidgets,
      );
      expect(find.text('4 turns'), findsWidgets);
      expect(find.text('The assistant is not switched on yet'), findsNothing);
      // What it is for and the way to ask lead, before what was asked.
      expect(
        tester.getBottomLeft(find.byType(FilledButton)).dy,
        lessThan(tester.getTopLeft(find.text('4 turns').first).dy),
      );

      final button = tester.widget<FilledButton>(find.byType(FilledButton));
      expect(button.onPressed, isNotNull);
    });

    testWidgets('an assistant that is off says so and cannot be asked', (tester) async {
      await start(status: 'ai-status-fresh');
      await open(tester, AssistantScreen(auth: auth, filters: filters));

      expect(find.text('The assistant is not switched on yet'), findsOneWidget);
      expect(find.textContaining('The gateway address has not been set.'), findsOneWidget);

      // Disabled, not merely styled as disabled: a question typed here would go nowhere.
      final button = tester.widget<FilledButton>(find.byType(FilledButton));
      expect(button.onPressed, isNull);
    });

    testWidgets('a thread draws the blocks the engine measured', (tester) async {
      await start();
      await open(tester, ConversationScreen(auth: auth, filters: filters, conversation: 5));

      expect(find.text('1,874,083.311 KWD'), findsOneWidget);
      expect(find.text('Revenue'), findsWidgets);
      // Five of seventy-six, said as such.
      expect(find.text('Showing 5 of 76 rows.'), findsOneWidget);
      expect(find.text('Delta Care Pharmacy'), findsWidgets);
      // The caution under the box is always on screen, not a one-time notice.
      expect(find.textContaining('Check anything you intend to act on'), findsOneWidget);
    });

    testWidgets(
      'an offer that was taken says that its draft is made, and an open one that it can be',
      (tester) async {
        await start();
        Map<String, dynamic> offer(String title, String? made) => {
          'path': '/strategy/companies/1/opportunities',
          'title': title,
          'parameters': {'title': title},
          'made': made,
        };
        await open(
          tester,
          Scaffold(
            body: ListView(
              children: [
                AnswerOffer(
                  offer('One distributor', '/strategy/pipeline/7'),
                  auth: auth,
                  filters: filters,
                ),
                AnswerOffer(offer('Two distributors', null), auth: auth, filters: filters),
              ],
            ),
          ),
        );

        expect(find.text('Made as a draft'), findsOneWidget);
        expect(find.text('Can be made for you'), findsOneWidget);
      },
    );

    testWidgets('a table that fits is a table, and one that cannot is rows', (tester) async {
      await start();
      await open(tester, ConversationScreen(auth: auth, filters: filters, conversation: 5));

      // Three columns fit a phone, so the comparison stays scannable down the column.
      expect(find.byType(Table), findsOneWidget);
      // And nothing is behind a sideways scroll, where a figure can be read against the
      // wrong heading or missed entirely.
      expect(find.byType(DataTable), findsNothing);

      final table = tester.widget<Table>(find.byType(Table));
      expect(table.children.first.children, hasLength(3));
    });

    testWidgets('a period is written as a reader writes one', (tester) async {
      AnswerBlock of(List<String> begins) => AnswerBlock.from({
        'type': 'table',
        'columns': [
          {'key': 'period', 'label': 'Period', 'kind': 'period'},
          {'key': 'revenue', 'label': 'Revenue', 'kind': 'metric'},
        ],
        'rows': [
          for (final at in begins) {'period': at, 'revenue': '77,808.613 KWD'},
        ],
      })!;

      await start();
      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          locale: const Locale('en'),
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          supportedLocales: const [Locale('ar'), Locale('en')],
          home: Scaffold(
            body: ListView(
              children: [
                AnswerBlockView(block: of(['2026-11-01 00:00:00', '2026-12-01 00:00:00'])),
                AnswerBlockView(block: of(['2026-10-05 00:00:00', '2026-10-12 00:00:00'])),
              ],
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();

      expect(find.text('November 2026'), findsOneWidget);
      expect(find.text('December 2026'), findsOneWidget);
      expect(find.text('5 Oct 2026'), findsOneWidget);
      expect(find.textContaining('00:00:00'), findsNothing);
    });

    testWidgets('a wider answer keeps every figure, named', (tester) async {
      final wide = AnswerBlock.from({
        'type': 'table',
        'columns': [
          {'key': 'customer', 'label': 'Customer', 'kind': 'dimension'},
          {'key': 'revenue', 'label': 'Revenue', 'kind': 'metric'},
          {'key': 'profit', 'label': 'Gross profit', 'kind': 'metric'},
          {'key': 'margin', 'label': 'Margin', 'kind': 'metric'},
          {'key': 'orders', 'label': 'Orders', 'kind': 'metric'},
        ],
        'rows': [
          {
            'customer': 'Delta Care Pharmacy',
            'revenue': '77,808.613 KWD',
            'profit': '21,004.120 KWD',
            'margin': '27.0%',
            'orders': '4',
          },
        ],
      })!;

      await start();
      tester.view.physicalSize = const Size(390, 1200);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          supportedLocales: const [Locale('ar'), Locale('en')],
          home: Scaffold(
            body: ListView(children: [AnswerBlockView(block: wide)]),
          ),
        ),
      );
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(find.byType(Table), findsNothing);
      // Every measured column is still on screen, each beside the name of what it measures.
      for (final label in ['Revenue', 'Gross profit', 'Margin', 'Orders']) {
        expect(find.text(label), findsOneWidget);
      }
      expect(find.text('27.0%'), findsOneWidget);
      expect(find.textContaining('Delta Care Pharmacy'), findsOneWidget);
    });

    testWidgets('beside long figures the name of a line keeps its place', (tester) async {
      final block = AnswerBlock.from({
        'type': 'table',
        'columns': [
          {'key': 'customer', 'label': 'Customer', 'kind': 'dimension'},
          for (final key in ['revenue', 'cost', 'profit'])
            {'key': key, 'label': key, 'kind': 'metric'},
        ],
        'rows': [
          {
            'customer': 'Delta Care Pharmacy',
            for (final key in ['revenue', 'cost', 'profit']) key: '177,808,613.250 KWD',
          },
        ],
      })!;

      await start();
      tester.view.physicalSize = const Size(320, 1200);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          supportedLocales: const [Locale('ar'), Locale('en')],
          home: Scaffold(
            body: ListView(children: [AnswerBlockView(block: block)]),
          ),
        ),
      );
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(find.byType(Table), findsOneWidget);
      expect(tester.getSize(find.text('Delta Care Pharmacy')).width, greaterThan(60));
      for (final figure in find.text('177,808,613.250 KWD').evaluate()) {
        // The figure stands whole on its line, and its currency under it at most.
        expect(figure.size!.height, lessThan(50));
      }
    });

    testWidgets('a refusal is drawn as one', (tester) async {
      await start();
      await open(tester, ConversationScreen(auth: auth, filters: filters, conversation: 5));

      expect(find.textContaining('I cannot run SQL'), findsOneWidget);
      // One Text carries the lookups and the model together, which is why this is a contains.
      expect(find.textContaining('1 lookup'), findsWidgets);
    });

    testWidgets('a stored answer keeps its own column labels', (tester) async {
      // The thread was answered in English and is being read in Arabic. The answer is a
      // record of what was said, so its labels stay as they were; only the app's own
      // chrome follows the reader.
      await start();
      await open(
        tester,
        ConversationScreen(auth: auth, filters: filters, conversation: 5),
        locale: 'ar',
      );

      expect(find.text('Customer'), findsWidgets);
      expect(find.text('يُعرض 5 من أصل 76 صفاً.'), findsOneWidget);
      expect(find.textContaining('تحقّق من أودو'), findsOneWidget);

      // And it is laid out as English, not as English poured into an Arabic paragraph,
      // where the full stop of every sentence ends up at the head of the line.
      final paragraph = tester.widget<Text>(find.textContaining('Here are the five customers'));
      expect(paragraph.textDirection, TextDirection.ltr);
      expect(Directionality.of(tester.element(find.byType(ListView).first)), TextDirection.rtl);
    });

    testWidgets('a conversation can be deleted, and asks first', (tester) async {
      await start();
      await open(tester, ConversationScreen(auth: auth, filters: filters, conversation: 5));

      await tester.tap(find.byTooltip('Delete this conversation'));
      await tester.pumpAndSettle();

      // Asked, not done: the turns go with it and nothing brings them back.
      expect(find.textContaining('cannot be undone'), findsOneWidget);
      expect(client.deleted, isEmpty);

      await tester.tap(find.text('Delete'));
      await tester.pumpAndSettle();

      expect(client.deleted.single.path, endsWith('/ai/conversations/5'));
    });

    testWidgets('a conversation that does not exist yet offers no delete', (tester) async {
      await start();
      await open(tester, ConversationScreen(auth: auth, filters: filters));

      expect(find.byTooltip('Delete this conversation'), findsNothing);
    });

    testWidgets('asking sends the reader\'s words and nothing else', (tester) async {
      await start();
      await open(tester, ConversationScreen(auth: auth, filters: filters));

      await tester.enterText(find.byType(TextField), 'What were sales last week?');
      await tester.pump();
      await tester.tap(find.text('Ask'));
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(client.posted, hasLength(1));
      final sent = jsonDecode(client.posted.single) as Map<String, dynamic>;
      expect(sent['question'], 'What were sales last week?');
      // A new thread sends no id at all rather than a null the server must interpret.
      expect(sent.containsKey('conversation_id'), isFalse);
    });
  });

  group('a conversation that cannot be read, or a question that was not sent', () {
    // FLT-007. Both catches stored `'$cause'` and the one consumer rendered the constant
    // `assistant.failed`, so a refusal, a dead connection and a rate limit were the same red
    // sentence — "The question could not be sent" — and a refusal was presented as a
    // malfunction. The conversation list one level up has got this right for a withheld
    // title since it shipped.
    late AuthController auth;
    late FiltersController filters;
    late _AssistantClient client;

    Future<void> start({int conversationStatus = 200, int askStatus = 200}) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'en',
      });

      client = _AssistantClient(conversationStatus: conversationStatus, askStatus: askStatus);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester) async {
      tester.view.physicalSize = const Size(900, 4200);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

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
          home: ConversationScreen(auth: auth, filters: filters, conversation: 5),
        ),
      );

      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('a withheld conversation reads as withheld, with no retry', (tester) async {
      await start(conversationStatus: 403);
      await open(tester);

      expect(find.text('Not permitted'), findsOneWidget);
      expect(
        find.text('This conversation covers a company your account no longer has access to.'),
        findsOneWidget,
      );
      expect(find.byIcon(Signs.lock), findsOneWidget);
      expect(
        find.text('Try again'),
        findsNothing,
        reason: 'asking again for a conversation this account may not read is refused again',
      );
      expect(
        find.text('Ask about the figures in front of you'),
        findsNothing,
        reason: 'a refused conversation is not an empty one',
      );
    });

    testWidgets('no connection reads as no connection, with a retry', (tester) async {
      await start(conversationStatus: 0);
      await open(tester);

      expect(find.text('No connection'), findsOneWidget);
      expect(find.text('Try again'), findsOneWidget);
      expect(find.byIcon(Signs.wifiOff), findsOneWidget);
    });

    testWidgets('a server failure offers the retry and says nothing about permission', (
      tester,
    ) async {
      await start(conversationStatus: 500);
      await open(tester);

      expect(find.text('Something went wrong'), findsOneWidget);
      expect(find.text('Try again'), findsOneWidget);
      expect(find.text('Not permitted'), findsNothing);
    });

    /// Type a question and send it.
    Future<void> ask(WidgetTester tester) async {
      await tester.enterText(find.byType(TextField).first, 'What did we sell last week?');
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(FilledButton, 'Ask'));
      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('a rate-limited question says so, and not that it failed', (tester) async {
      await start(askStatus: 429);
      await open(tester);
      await ask(tester);

      expect(
        find.text('Too many questions just now. Wait a moment and ask again.'),
        findsOneWidget,
      );
      expect(find.text('The question could not be sent. Try again.'), findsNothing);
    });

    testWidgets('a question that never left the handset says the connection, not the server', (
      tester,
    ) async {
      await start(askStatus: 0);
      await open(tester);
      await ask(tester);

      expect(
        find.text('There is no connection, so the question was not sent. It is still in the box.'),
        findsOneWidget,
      );
    });

    testWidgets('a refused question is a refusal, not a malfunction', (tester) async {
      await start(askStatus: 403);
      await open(tester);
      await ask(tester);

      expect(
        find.text('Your account may not ask this. The question is still in the box.'),
        findsOneWidget,
      );
      expect(find.text('The question could not be sent. Try again.'), findsNothing);
    });

    testWidgets('and the words the reader typed are handed back whichever it was', (tester) async {
      await start(askStatus: 429);
      await open(tester);
      await ask(tester);

      expect(
        tester.widget<TextField>(find.byType(TextField).first).controller?.text,
        'What did we sell last week?',
      );
    });
  });
}
