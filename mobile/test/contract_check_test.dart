import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/env.dart';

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
}
