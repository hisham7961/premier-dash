/// The handshake that keeps an old build from quietly misreading a new server.
///
/// These are the only tests in the app that are about a failure the owner would otherwise
/// never see: not a crash, but a dash where a figure belongs.
library;

import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/env.dart';

ApiClient _clientFor(
  http.Response Function(http.Request request) answer, {
  void Function(ApiException)? onMismatch,
  List<http.Request>? seen,
}) {
  return ApiClient(
    baseUrl: 'https://example.test/api/v1',
    readToken: () async => 'token',
    onContractMismatch: onMismatch,
    inner: MockClient((request) async {
      seen?.add(request);
      return answer(request);
    }),
  );
}

http.Response _json(Map<String, Object?> body, int status, {int contract = 7}) => http.Response(
  jsonEncode(body),
  status,
  headers: {'content-type': 'application/json', 'x-premier-contract': '$contract'},
);

/// An answer from a server this build agrees with, so the compatibility check passes and the
/// test is about whatever else it is about.
http.Response _agreeing(Map<String, Object?> body, int status) =>
    _json(body, status, contract: Env.contract);

void main() {
  group('API contract', () {
    test('every request says which contract this build was compiled against', () async {
      final seen = <http.Request>[];
      final client = _clientFor((_) => _agreeing({'data': {}}, 200), seen: seen);

      await client.get('/dashboard');

      expect(seen.single.headers['X-Premier-Contract'], '${Env.contract}');
    });

    test('the contract the server reports is remembered for the settings screen', () async {
      final client = _clientFor((_) => _agreeing({'data': {}}, 200));

      expect(client.serverContract, isNull);
      await client.get('/dashboard');
      expect(client.serverContract, Env.contract);
    });

    test('a disagreeing contract is remembered even though the call is refused', () async {
      // Settings shows both numbers side by side, and that screen is most worth reading
      // precisely when they differ — so the value has to survive the refusal.
      final client = _clientFor((_) => _json({'data': {}}, 200, contract: 7));

      await expectLater(client.get('/dashboard'), throwsA(isA<ApiException>()));

      expect(client.serverContract, 7);
    });

    test('a server answering 200 on a contract this build does not know is refused', () async {
      // The server answers 200 whenever it cannot read the request's contract header, which a
      // proxy that folds or strips headers makes routine. Without a check of its own the app
      // would draw figures shaped for a server it does not understand.
      ApiException? reported;
      final client = _clientFor(
        (_) => _json({'data': {}}, 200, contract: Env.contract + 3),
        onMismatch: (error) => reported = error,
      );

      await expectLater(
        client.get('/dashboard'),
        throwsA(
          isA<ApiException>()
              .having((e) => e.appIsTooOld, 'appIsTooOld', isTrue)
              .having((e) => e.serverContract, 'serverContract', Env.contract + 3),
        ),
      );

      expect(reported?.code, 'client_outdated');
    });

    test('a 426 reads as "this app is too old", not as a generic failure', () async {
      ApiException? reported;
      final client = _clientFor(
        (_) => _json({
          'error': 'client_outdated',
          'message': 'This version of the app is too old for this server.',
          'contract': {'server': 7, 'oldest_supported_client': 5, 'client': 2},
        }, 426),
        onMismatch: (error) => reported = error,
      );

      await expectLater(
        client.get('/dashboard'),
        throwsA(
          isA<ApiException>()
              .having((e) => e.appIsTooOld, 'appIsTooOld', isTrue)
              .having((e) => e.isContractMismatch, 'isContractMismatch', isTrue)
              .having((e) => e.serverContract, 'serverContract', 7),
        ),
      );

      // The app is told once, by callback, so one screen can take over the whole app rather
      // than every caller having to remember to check.
      expect(reported?.code, 'client_outdated');
    });

    test('a 409 reads as "the server is behind", the other way round', () async {
      final client = _clientFor(
        (_) => _json({
          'error': 'server_outdated',
          'message': 'This server is older than the app.',
          'contract': {'server': 2, 'oldest_supported_client': 1, 'client': 5},
        }, 409),
      );

      await expectLater(
        client.get('/dashboard'),
        throwsA(
          isA<ApiException>()
              .having((e) => e.isContractMismatch, 'isContractMismatch', isTrue)
              .having((e) => e.appIsTooOld, 'appIsTooOld', isFalse),
        ),
      );
    });

    test('a contract refusal is never mistaken for being signed out', () async {
      // The distinction matters: signing out on a stale build sends the owner to a login
      // screen that will land them back in exactly the same place.
      var signedOut = false;
      final client = ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        onUnauthenticated: () => signedOut = true,
        inner: MockClient(
          (_) async => _json({
            'error': 'client_outdated',
            'message': 'too old',
            'contract': {'server': 7, 'oldest_supported_client': 5, 'client': 2},
          }, 426),
        ),
      );

      await expectLater(client.get('/dashboard'), throwsA(isA<ApiException>()));
      expect(signedOut, isFalse);
    });

    test('an ordinary 409 is not treated as a contract problem', () async {
      final client = _clientFor((_) => _json({'error': 'conflict', 'message': 'nope'}, 409));

      await expectLater(
        client.get('/dashboard'),
        throwsA(
          isA<ApiException>().having((e) => e.isContractMismatch, 'isContractMismatch', isFalse),
        ),
      );
    });
  });
}
