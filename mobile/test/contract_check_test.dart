import 'dart:async';
import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// The compatibility check this build makes for itself.
///
/// The server checks the contract as well, but it can only check a header it can read, and
/// anything between the phone and the server is free to fold, strip or rewrite one. When that
/// happens the server treats the request as coming from something that sends no header and
/// answers in full, so an outdated build would be handed figures shaped for a server it does
/// not understand — and would draw them calmly, which is the failure the whole mechanism
/// exists to prevent. Every answer states its contract, so the build compares it with its own.
void main() {
  ApiClient clientAnswering({
    required int serverContract,
    int status = 200,
    void Function(ApiException)? onMismatch,
  }) {
    return ApiClient(
      baseUrl: 'https://example.test/api/v1',
      readToken: () async => 'token',
      onContractMismatch: onMismatch,
      inner: MockClient((request) async {
        return http.Response(
          jsonEncode({'data': <String, dynamic>{}}),
          status,
          headers: {'content-type': 'application/json', 'x-premier-contract': '$serverContract'},
        );
      }),
    );
  }

  test('an answer from the contract this build knows is served', () async {
    final client = clientAnswering(serverContract: Env.contract);

    await expectLater(client.get('/dashboard'), completes);
  });

  test('a newer server is refused even when it answered 200', () async {
    ApiException? reported;
    final client = clientAnswering(
      serverContract: Env.contract + 1,
      onMismatch: (e) => reported = e,
    );

    await expectLater(
      client.get('/dashboard'),
      throwsA(
        isA<ApiException>()
            .having((e) => e.code, 'code', 'client_outdated')
            .having((e) => e.isContractMismatch, 'isContractMismatch', true)
            .having((e) => e.appIsTooOld, 'appIsTooOld', true)
            .having((e) => e.serverContract, 'serverContract', Env.contract + 1),
      ),
    );

    expect(reported, isNotNull, reason: 'The app has to be told to show the update screen.');
  });

  test('an older server is refused the other way round', () async {
    final client = clientAnswering(serverContract: Env.contract - 1);

    await expectLater(
      client.get('/dashboard'),
      throwsA(
        isA<ApiException>()
            .having((e) => e.code, 'code', 'server_outdated')
            .having((e) => e.appIsTooOld, 'appIsTooOld', false),
      ),
    );
  }, skip: Env.contract <= 1 ? 'No contract below this build exists yet.' : null);

  test('an answer with no contract header is served rather than refused', () async {
    // Nothing to compare against: refusing here would break against any deployment that has
    // the middleware switched off, and would read as "update your app" for no reason.
    final client = ApiClient(
      baseUrl: 'https://example.test/api/v1',
      readToken: () async => 'token',
      inner: MockClient(
        (request) async => http.Response(
          jsonEncode({'data': <String, dynamic>{}}),
          200,
          headers: {'content-type': 'application/json'},
        ),
      ),
    );

    await expectLater(client.get('/dashboard'), completes);
  });

  test('the server own refusal still wins and is not re-labelled', () async {
    final client = ApiClient(
      baseUrl: 'https://example.test/api/v1',
      readToken: () async => 'token',
      inner: MockClient(
        (request) async => http.Response(
          jsonEncode({
            'error': 'client_outdated',
            'message': 'This version of the app is too old for this server.',
            'contract': {'server': 9, 'oldest_supported_client': 7, 'client': Env.contract},
          }),
          426,
          headers: {'content-type': 'application/json', 'x-premier-contract': '9'},
        ),
      ),
    );

    await expectLater(
      client.get('/dashboard'),
      throwsA(
        isA<ApiException>()
            .having((e) => e.status, 'status', 426)
            .having((e) => e.code, 'code', 'client_outdated')
            .having((e) => e.serverContract, 'serverContract', 9),
      ),
    );
  });
  test('a mismatch this build found itself reaches the update screen the same way', () async {
    // AuthController keys the update screen off `isContractMismatch` and reads both numbers
    // from the error. A refusal raised here has to answer those three the same way a server
    // refusal does, or the client-side check would end in a bare failure dialog instead.
    final client = clientAnswering(serverContract: Env.contract + 1);

    try {
      await client.get('/dashboard');
      fail('A disagreeing contract should not have been served.');
    } on ApiException catch (error) {
      expect(error.isContractMismatch, isTrue);
      expect(error.appIsTooOld, isTrue);
      expect(error.serverContract, Env.contract + 1);
    }
  });

  group('the error contract the layer declares', () {
    // FLT-001. Every caller in this app catches `on ApiException`, because that is what this
    // layer documents as its failure. The success-path decode asserted the body was JSON
    // instead of reading it, so a 2xx whose body is not JSON threw a FormatException straight
    // through every one of those catches: `AuthController.refreshSession` has only an
    // `on ApiException`, so a malformed answer escaped `bootstrap()` entirely and the splash
    // screen's spinner became the app's last state.
    ApiClient answering(String body, {String contentType = 'text/html', int status = 200}) =>
        ApiClient(
          baseUrl: 'https://example.test/api/v1',
          readToken: () async => 'token',
          inner: MockClient(
            (request) async => http.Response(
              body,
              status,
              headers: {
                'content-type': contentType,
                contractHeader.toLowerCase(): '${Env.contract}',
              },
            ),
          ),
        );

    test('a 200 carrying a proxy page is an ApiException, not a FormatException', () async {
      final client = answering('<!DOCTYPE html><html><body>Captive portal</body></html>');

      await expectLater(
        client.get('/dashboard'),
        throwsA(
          isA<ApiException>()
              .having((e) => e.code, 'code', 'malformed_response')
              .having((e) => e.status, 'status', 200),
        ),
      );
    });

    test('a truncated JSON body is refused the same way', () async {
      final client = answering('{"data": {"revenue"', contentType: 'application/json');

      await expectLater(
        client.get('/dashboard'),
        throwsA(isA<ApiException>().having((e) => e.code, 'code', 'malformed_response')),
      );
    });

    test('a malformed answer never reads as offline', () async {
      // `isOffline` is status 0 and the login screen renders it as "you are in a lift".
      // A server that answered is not a server that could not be reached.
      final client = answering('not json at all');

      try {
        await client.get('/dashboard');
        fail('A body this layer cannot read is not an answer.');
      } on ApiException catch (error) {
        expect(error.isOffline, isFalse);
        expect(error.isContractMismatch, isFalse);
      }
    });

    test('a body that decodes to something other than an object still arrives', () async {
      // A bare list or number is valid JSON and is wrapped under `data`, as before.
      final client = answering('[1, 2, 3]', contentType: 'application/json');

      expect(await client.get('/dashboard'), {
        'data': [1, 2, 3],
      });
    });

    test('an unencodable request body is reported as a client fault, not thrown raw', () async {
      final client = answering('{}', contentType: 'application/json');

      await expectLater(
        client.post('/dashboard', body: {'when': DateTime(2026)}),
        throwsA(isA<ApiException>().having((e) => e.code, 'code', 'client')),
      );
    });
  });

  group('the splash screen can never be terminal', () {
    // FLT-001's real damage. `_PremierAppState._start()` awaits `bootstrap()` with no catch
    // and `AuthStage.starting` renders a bare spinner, so anything that escapes the auth
    // controller's `on ApiException` strands the app with no diagnosis and no sign-in button
    // that works.
    AuthController controllerAnswering(http.Response Function(http.BaseRequest) answer) {
      SharedPreferences.setMockInitialValues({});
      return AuthController(store: _TokenStore(), httpClient: MockClient((r) async => answer(r)));
    }

    test('a malformed /auth/me lands on the sign-in screen with a reason', () async {
      final auth = controllerAnswering(
        (_) => http.Response(
          '<!DOCTYPE html><html><body>Gateway</body></html>',
          200,
          headers: {'content-type': 'text/html', contractHeader.toLowerCase(): '${Env.contract}'},
        ),
      );

      await auth.bootstrap(biometricRequired: false);

      expect(auth.stage, AuthStage.signedOut, reason: 'the spinner must not be the last state');
      expect(auth.lastError, isNotNull, reason: 'a dead end with no reason is not diagnosable');
      addTearDown(auth.dispose);
    });

    test('a /auth/me that identifies nobody is refused rather than cast', () async {
      // The cast twin: `user['id'] as int` threw a _TypeError, which is not an ApiException
      // either. An identity cannot be invented, so this is still a failure — but it is now
      // the failure this layer declares.
      final auth = controllerAnswering(
        (_) => http.Response(
          jsonEncode({
            'user': {'name': 'Owner', 'email': 'owner@example.test'},
          }),
          200,
          headers: {
            'content-type': 'application/json',
            contractHeader.toLowerCase(): '${Env.contract}',
          },
        ),
      );

      await auth.bootstrap(biometricRequired: false);

      expect(auth.stage, AuthStage.signedOut);
      expect(auth.lastError, isNotNull);
      addTearDown(auth.dispose);
    });

    test('an id the server sent as a string is read rather than rejected', () async {
      final auth = controllerAnswering(
        (_) => http.Response(
          jsonEncode({
            'user': {
              'id': '14',
              'name': 'Owner',
              'email': 'owner@example.test',
              'permissions': <String>[],
              'companies': <dynamic>[],
            },
          }),
          200,
          headers: {
            'content-type': 'application/json',
            contractHeader.toLowerCase(): '${Env.contract}',
          },
        ),
      );

      await auth.bootstrap(biometricRequired: false);

      expect(auth.stage, AuthStage.ready);
      expect(auth.user?.id, 14);
      addTearDown(auth.dispose);
    });

    test('signing in against a malformed answer says why instead of going quiet', () async {
      final auth = controllerAnswering(
        (_) => http.Response(
          'not json',
          200,
          headers: {'content-type': 'text/html', contractHeader.toLowerCase(): '${Env.contract}'},
        ),
      );
      await auth.bootstrap(biometricRequired: false);
      auth.lastError = null;

      await auth.signIn(email: 'a@b.test', password: 'x', deviceName: 'handset');

      expect(auth.busy, isFalse);
      expect(auth.lastError, isNotNull, reason: 'a silent no-op button is not a failure message');
      addTearDown(auth.dispose);
    });
  });

  group('a 401 ends the session whatever else the answer says', () {
    // FLT-015. `_contractMismatch` reads only the header and this build's own number — never
    // the status — and it was consulted first, so a 401 carrying a newer contract became
    // `client_outdated` and `onUnauthenticated` was never called: the dead token stayed on
    // the device until the owner installed a newer build.
    test('even when it carries a contract this build does not know', () async {
      var signedOut = 0;
      var mismatched = 0;

      final client = ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        onUnauthenticated: () => signedOut++,
        onContractMismatch: (_) => mismatched++,
        inner: MockClient(
          (request) async => http.Response(
            jsonEncode({'error': 'unauthenticated', 'message': 'Unauthenticated.'}),
            401,
            headers: {
              'content-type': 'application/json',
              contractHeader.toLowerCase(): '${Env.contract + 1}',
            },
          ),
        ),
      );

      await expectLater(client.get('/dashboard'), throwsA(isA<ApiException>()));

      expect(signedOut, 1, reason: 'the token the server has stopped honouring has to go');
      expect(mismatched, 0, reason: 'the session ending is the fact that has to act');
    });

    test('and a plain 401 still does, as it always did', () async {
      var signedOut = 0;

      final client = ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        onUnauthenticated: () => signedOut++,
        inner: MockClient(
          (request) async => http.Response(
            jsonEncode({'error': 'unauthenticated', 'message': 'Unauthenticated.'}),
            401,
            headers: {
              'content-type': 'application/json',
              contractHeader.toLowerCase(): '${Env.contract}',
            },
          ),
        ),
      );

      await expectLater(client.get('/dashboard'), throwsA(isA<ApiException>()));
      expect(signedOut, 1);
    });
  });

  group('the request deadline', () {
    // FLT-014. `.timeout()` sat on `send` alone, which resolves when the response *headers*
    // arrive. A server that answered 200 and then stopped sending left
    // `Response.fromStream` awaiting with nothing to interrupt it: the screen's spinner
    // never resolved and no error ever arrived.
    test('covers the body, not only the headers', () async {
      final client = ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        inner: _HeadersThenNothing(),
      );

      await expectLater(
        client
            .get('/dashboard')
            .timeout(
              const Duration(seconds: 40),
              onTimeout: () => throw StateError('the request never gave up'),
            ),
        throwsA(isA<ApiException>().having((e) => e.code, 'code', 'timeout')),
      );
    }, timeout: const Timeout(Duration(seconds: 60)));
  });
}

/// Answers with headers and then stops: a stream that never closes and never adds.
///
/// This is the shape of a stalled upstream, a proxy that dropped the connection without
/// resetting it, and a mobile network that went away mid-answer.
class _HeadersThenNothing extends http.BaseClient {
  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async => http.StreamedResponse(
    StreamController<List<int>>().stream,
    200,
    headers: {'content-type': 'application/json', contractHeader.toLowerCase(): '${Env.contract}'},
    request: request,
  );
}

/// A store that reports a session, so `bootstrap` goes on to ask the server who it belongs to.
class _TokenStore extends SecureStore {
  @override
  Future<String?> readToken() async => 'fixture-token';

  @override
  Future<void> writeToken(String token) async {}

  @override
  Future<void> clearToken() async {}

  @override
  Future<void> clearAll() async {}

  @override
  Future<String?> readDeviceId() async => 'fixture-device';

  @override
  Future<void> writeDeviceId(String id) async {}
}
