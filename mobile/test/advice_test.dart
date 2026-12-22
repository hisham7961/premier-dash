/// What a policy of this platform has to say about something it let through.
///
/// It is said beside the answer and not in it, so it is heard in one place for every screen. A
/// screen that had to remember to look would sooner or later be one that did not.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/app.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:shared_preferences/shared_preferences.dart';

const _arabic = 'توجد مخالفة مسجَّلة.';

/// An answer, with the sentence a policy has for it.
http.Response _answer(String? said, {int status = 200}) => http.Response(
  '{"data":{}}',
  status,
  headers: {
    'content-type': 'application/json',
    contractHeader.toLowerCase(): '${Env.contract}',
    'x-guardrail-message': ?said,
  },
);

ApiClient _client(http.Response answer, {required void Function(String) hears}) => ApiClient(
  baseUrl: 'https://example.test/api/v1',
  readToken: () async => 'token',
  onAdvised: hears,
  inner: MockClient((_) async => answer),
);

void main() {
  test(
    'it is heard with whatever was answered, a file as well, in the language it is in',
    () async {
      final heard = <String>[];
      final advised = _client(_answer(Uri.encodeComponent(_arabic)), hears: heard.add);

      await advised.post('/legal/approvals/3/approval');
      await advised.openDownload('/exports/3/download');
      await _client(_answer(null), hears: heard.add).get('/exports');

      expect(heard, [_arabic, _arabic]);
    },
  );

  test('what was stopped has its reason as its refusal, and is not advice as well', () async {
    final heard = <String>[];

    // Held for a person, and refused.
    for (final status in [409, 423]) {
      final answer = _answer(Uri.encodeComponent(_arabic), status: status);
      final stopped = _client(answer, hears: heard.add);

      await expectLater(stopped.post('/exports'), throwsA(isA<ApiException>()));
      await expectLater(stopped.openDownload('/exports/3/download'), throwsA(isA<ApiException>()));
    }
    expect(heard, isEmpty);
  });

  test('a sentence cut short on the way does not undo what it was about', () async {
    final heard = <String>[];
    final cut = _client(_answer('%D8%AA%D'), hears: heard.add);

    await expectLater(cut.post('/legal/approvals/3/approval'), completes);
    expect(heard, isEmpty);
  });

  testWidgets('the app says it over whatever is on the screen', (tester) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://example.test/api/v1',
      'premier.locale': 'en',
    });
    final auth = AuthController(
      store: _Store(),
      httpClient: MockClient((_) async => _answer(Uri.encodeComponent(_arabic))),
    );
    await auth.bootstrap(biometricRequired: false);

    await tester.pumpWidget(
      MaterialApp(
        scaffoldMessengerKey: auth.messengerKey,
        home: const Scaffold(body: Text('Exports')),
      ),
    );
    await auth.api.post('/exports');
    await tester.pump();

    expect(find.widgetWithText(SnackBar, _arabic), findsOneWidget);
  });

  testWidgets('the app that is shipped listens with that key', (tester) async {
    SharedPreferences.setMockInitialValues(const {});
    await tester.pumpWidget(const PremierApp());
    await tester.pump();

    expect(
      tester.widget<MaterialApp>(find.byType(MaterialApp)).scaffoldMessengerKey,
      isNotNull,
      reason: 'without it nothing said here is ever drawn',
    );
    await tester.pumpWidget(const SizedBox());
    await tester.pump(const Duration(seconds: 1));
  });
}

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
