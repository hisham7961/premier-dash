/// Whoever leaves the assistant before the first answer finds the question where it was, and goes on
/// in the one conversation. Nothing is asked twice.
library;

import 'dart:async';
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
import 'package:premier_dashboard/data/open_questions.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/assistant_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

class _Store extends SecureStore {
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

typedef _Said = ({int status, Map<String, dynamic> body});

/// Answers a question when the test says so.
class _Client extends http.BaseClient {
  final asked = <Map<String, dynamic>>[];
  final answers = <Completer<_Said>>[];

  Completer<_Said> get last => answers.last;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    var said = (
      status: 200,
      body: <String, dynamic>{'data': <dynamic>[], 'meta': <String, dynamic>{}},
    );

    if (path == '/ai/conversations/ask') {
      asked.add(jsonDecode((request as http.Request).body) as Map<String, dynamic>);
      answers.add(Completer());
      said = await last.future;
    } else if (path == '/auth/me' || path == '/companies' || path == '/ai/status') {
      final name = {'/auth/me': 'me', '/companies': 'companies'}[path] ?? 'ai-status-en';
      said = (
        status: 200,
        body: jsonDecode(
          File('../tools/screens/fixtures/$name.json').readAsStringSync(),
        ) as Map<String, dynamic>,
      );
    } else if (path == '/ai/conversations/78') {
      said = (
        status: 200,
        body: {
          'data': {
            'id': 78,
            'messages': [
              _turn(1, 'user', 'Asked at the desk'),
              _turn(2, 'assistant', 'Said there'),
            ],
          },
        },
      );
    }

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(said.body))),
      said.status,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}

Map<String, dynamic> _turn(int id, String role, String text) => {
  'id': id,
  'role': role,
  'state': 'answered',
  'content': text,
  'blocks': [
    if (role == 'assistant') {'type': 'paragraph', 'text': text},
  ],
};

_Said _answer(String question, {int conversation = 77, bool joined = false}) => (
  status: 201,
  body: {
    'data': {
      'conversation': {'id': conversation, 'message_count': 2},
      'joined': joined,
      'question': _turn(11, 'user', question),
      'message': _turn(12, 'assistant', 'Answer to $question'),
    },
  },
);

void main() {
  late AuthController auth;
  late FiltersController filters;
  late _Client client;

  setUp(() async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': 'en',
    });
    client = _Client();
    auth = AuthController(store: _Store(), httpClient: client);
    filters = FiltersController();
    await auth.bootstrap(biometricRequired: false);
  });

  Future<void> settle(WidgetTester tester) async {
    for (var turn = 0; turn < 10; turn++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
  }

  Future<void> show(WidgetTester tester, Widget screen) async {
    tester.view.physicalSize = const Size(900, 3000);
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
        home: screen,
      ),
    );
    await settle(tester);
  }

  Widget conversation(int key, {int? id}) =>
      ConversationScreen(key: ValueKey(key), auth: auth, filters: filters, conversation: id);
  Future<void> ask(WidgetTester tester, String words) async {
    await tester.enterText(find.byType(TextField).last, words);
    await tester.testTextInput.receiveAction(TextInputAction.send);
    await settle(tester);
  }

  testWidgets(
    'a question left before its answer stands there again, and the next goes on with it',
    (tester) async {
      await show(tester, conversation(1));
      await ask(tester, 'What was revenue?');
      expect(client.asked, hasLength(1));

      await show(tester, const SizedBox());
      await show(tester, conversation(2));
      expect(find.textContaining('What was revenue?'), findsOneWidget);
      expect(client.asked, hasLength(1), reason: 'coming back asks nothing');

      client.last.complete(_answer('What was revenue?'));
      await settle(tester);
      expect(find.textContaining('Answer to What was revenue?'), findsOneWidget);

      await ask(tester, 'And in May?');
      expect(client.asked.last['conversation_id'], 77);
      client.last.complete(_answer('And in May?'));
      await settle(tester);
    },
  );

  testWidgets('an answer that came while nobody was there is shown once', (tester) async {
    await show(tester, conversation(1));
    await ask(tester, 'What was revenue?');
    await show(tester, const SizedBox());
    client.last.complete(_answer('What was revenue?'));
    await settle(tester);

    await show(tester, conversation(2));
    expect(find.textContaining('Answer to What was revenue?'), findsOneWidget);
    await show(tester, conversation(3));
    expect(find.textContaining('Answer to What was revenue?'), findsNothing);
  });

  testWidgets(
    'what has to wait is put again, and what joined another conversation opens it whole',
    (tester) async {
      await show(tester, conversation(1));
      await ask(tester, 'What was revenue?');
      client.last.complete((
        status: 409,
        body: {
          'message': 'Not done.',
          'problems': ['still_answering'],
        },
      ));
      await settle(tester);
      expect(client.asked, hasLength(2));

      client.last.complete(_answer('What was revenue?', conversation: 78, joined: true));
      await settle(tester);
      expect(find.textContaining('Asked at the desk'), findsOneWidget);
      expect(find.textContaining('Said there'), findsOneWidget);
    },
  );

  testWidgets(
    'a question that was told to wait names the conversation it waited for, by itself and when it is asked again',
    (tester) async {
      Future<void> wait() async {
        client.last.complete((
          status: 409,
          body: {
            'problems': ['still_answering'],
            'conversation_id': 78,
          },
        ));
        await settle(tester);
      }

      await show(tester, conversation(1));
      await ask(tester, 'What was revenue?');
      expect(client.asked.single.keys, isNot(contains('conversation_id')));
      for (var tries = 0; tries < 6; tries++) {
        await wait();
      }
      expect(client.asked, hasLength(6));

      // The words are in the box again. Whoever sends them goes on where they waited.
      await ask(tester, 'What was revenue?');
      expect(client.asked, hasLength(7));
      for (final one in client.asked.skip(1)) {
        expect((one['conversation_id'], one['waited']), (78, true));
      }
      client.last.complete(_answer('What was revenue?', conversation: 78, joined: true));
      await settle(tester);
      expect(find.textContaining('Said there'), findsOneWidget);
    },
  );

  test(
    'another place, another choice of companies and the next session know nothing of it',
    () async {
      final open = OpenQuestions();
      final about = {'kind': 'strategy_company', 'id': '3'};
      final place = OpenQuestions.placeOf(about, [2, 1]);
      final never = Completer<Answered>().future;
      final one = open.put(
        place,
        said: 'Why?',
        typed: true,
        conversation: null,
        send: (apart, waitsFor) => never,
      );

      expect(open.leftAt(OpenQuestions.placeOf(about, [1, 2]), null), same(one));
      expect(open.leftAt(OpenQuestions.placeOf(about, [1]), null), isNull);
      expect(open.leftAt(OpenQuestions.placeOf({...about, 'id': '4'}, [1, 2]), null), isNull);
      expect(open.leftAt(place, 9), isNull);

      bool? apart;
      open.begunAnother(place);
      expect(open.leftAt(place, null), isNull);
      open.put(
        place,
        said: 'And?',
        typed: true,
        conversation: null,
        send: (wish, _) {
          apart = wish;
          return never;
        },
      );
      expect(apart, isTrue);

      open.clear();
      expect(open.leftAt(place, null), isNull);
    },
  );
}
