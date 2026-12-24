/// A server that does not answer is not a reader who signed out, and a refusal ends only the
/// session it was given to.
library;

import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/unreached_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

class _Store extends SecureStore {
  String? token = 'the first';

  @override
  Future<String?> readToken() async => token;
  @override
  Future<void> writeToken(String value) async => token = value;
  @override
  Future<void> clearToken() async => token = null;
  @override
  Future<String?> readDeviceId() async => 'device';
  @override
  Future<void> writeDeviceId(String id) async {}
  @override
  Future<void> clearAll() async => token = null;
}

const _reader = {
  'user': {
    'id': 1,
    'name': 'Reader',
    'email': 'reader@premier-dash.test',
    'permissions': <String>[],
    'companies': <dynamic>[],
    'security': {'must_change_password': false, 'two_factor_enabled': false},
  },
};

http.Response _says(int status, [Object body = const {}]) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json', contractHeader.toLowerCase(): '${Env.contract}'},
);

void main() {
  late _Store store;
  late int status;
  late AuthController auth;

  setUp(() {
    SharedPreferences.setMockInitialValues({'premier.locale': 'en'});
    store = _Store();
    status = 200;
    auth = AuthController(
      store: store,
      downloadDirectory: () async => Directory.systemTemp,
      httpClient: MockClient((request) async {
        if (status == 0) throw const SocketException('down');

        return _says(status, status == 200 ? _reader : const {});
      }),
    );
  });

  for (final (how, answer, word) in [
    ('is not there', 0, 'offline'),
    ('is down', 503, 'unavailable'),
  ]) {
    test('a reader whose session is good keeps it while the server $how', () async {
      status = answer;
      await auth.bootstrap(biometricRequired: false);
      expect(auth.stage, AuthStage.unreached);
      expect(auth.lastError, word);
      expect(store.token, 'the first');

      status = 200;
      await auth.refreshSession();
      expect(auth.stage, AuthStage.ready);

      status = answer;
      await auth.refreshSession();
      expect(auth.stage, AuthStage.ready, reason: 'the page they are on stays');
    });
  }

  testWidgets('it is said, tried again by itself, and left for the sign-in on request', (
    tester,
  ) async {
    status = 503;
    await tester.runAsync(() => auth.bootstrap(biometricRequired: false));
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        locale: const Locale('en'),
        supportedLocales: const [Locale('en'), Locale('ar')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        home: UnreachedScreen(auth: auth),
      ),
    );
    await tester.pump();
    expect(find.text('The server is not answering'), findsOneWidget);

    status = 200;
    await tester.pump(const Duration(seconds: 16));
    await tester.pump();
    expect(auth.stage, AuthStage.ready);

    await tester.runAsync(auth.signInAgain);
    expect(auth.stage, AuthStage.signedOut);
    expect(store.token, isNull);
  });

  test('a late refusal of the last session does not end the one opened since', () async {
    var ended = 0;
    final slow = Completer<http.Response>();
    final client = ApiClient(
      baseUrl: 'https://example.test/api/v1',
      readToken: store.readToken,
      onUnauthenticated: () => ended++,
      inner: MockClient((request) => slow.future),
    );
    final asked = client.get('/orders');
    await Future<void>.delayed(Duration.zero);
    store.token = 'the second';
    slow.complete(_says(401));
    await expectLater(asked, throwsA(isA<ApiException>()));
    expect(ended, 0);

    await expectLater(client.get('/orders'), throwsA(isA<ApiException>()));
    expect(ended, 1);
  });
}
