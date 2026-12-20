/// What the end of a session takes with it.
///
/// Three findings with one cause: the teardown was written out three times — `signOut`,
/// `refreshSession`'s 401 branch and the client's `onUnauthenticated` hook — and the copies
/// had drifted. Only one of the three cleared the downloaded exports (FLT-009); none of them
/// touched the company scope, the reporting currency or the period (FLT-008); and nothing
/// anywhere cleared a ranking panel's saved question (FLT-018), because nothing in the code
/// recorded which preferences belong to the handset and which belong to the reader.
///
/// A handset handed from one reader to the next is the case the sign-out path was written
/// for. These hold the whole of it.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:shared_preferences/shared_preferences.dart';

class _Store extends SecureStore {
  String? token = 'fixture-token';
  String? deviceId = 'fixture-device';

  @override
  Future<String?> readToken() async => token;

  @override
  Future<void> writeToken(String value) async => token = value;

  @override
  Future<void> clearToken() async => token = null;

  @override
  Future<String?> readDeviceId() async => deviceId;

  @override
  Future<void> writeDeviceId(String id) async => deviceId = id;

  @override
  Future<void> clearAll() async {
    token = null;
    deviceId = null;
  }
}

/// Answers `/auth/me` as the status it is told to, so a session can be ended by the server
/// rather than by the reader.
class _Server extends http.BaseClient {
  /// 200 until a test ends the session from the server's side.
  int meStatus = 200;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    final status = meStatus;

    final body = status != 200
        ? {'error': 'unauthenticated', 'message': 'Unauthenticated.'}
        : path == '/auth/me'
        ? {
            'user': {
              'id': 1,
              'name': 'Reader',
              'email': 'reader@premier-dash.test',
              'permissions': <String>[],
              'companies': <dynamic>[],
              'security': {'must_change_password': false, 'two_factor_enabled': false},
            },
          }
        : {'data': <String, dynamic>{}};

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      status,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}

void main() {
  late Directory cache;

  setUp(() {
    cache = Directory.systemTemp.createTempSync('premier-session-scope');
  });

  tearDown(() {
    if (cache.existsSync()) cache.deleteSync(recursive: true);
  });

  /// A controller with a session in progress, a filter scope the reader chose, a saved
  /// ranking question and a downloaded export on disk.
  Future<({AuthController auth, FiltersController filters, _Store store, _Server server})>
  aSession({Map<String, Object> preferences = const {}}) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': 'en',
      'premier.theme': 'dark',
      'premier.biometric': true,
      'premier.sales.ranking': ['brand', 'revenue', 'desc', '10'],
      ...preferences,
    });

    final store = _Store();
    final server = _Server();
    final auth = AuthController(
      store: store,
      httpClient: server,
      downloadDirectory: () async => cache,
    );
    final filters = FiltersController();
    auth.onSessionEnded = filters.reset;

    await auth.bootstrap(biometricRequired: false);

    filters
      ..setPreset('this_quarter')
      ..setCompanies({4, 7})
      ..setCurrency('AED')
      ..setTax('breakdown');

    final exports = Directory('${cache.path}/exports')..createSync(recursive: true);
    File('${exports.path}/invoices-2026.xlsx').writeAsStringSync('a year of invoices');

    return (auth: auth, filters: filters, store: store, server: server);
  }

  void expectEverythingSessionScopedIsGone(FiltersController filters, SharedPreferences prefs) {
    expect(filters.preset, 'last_30_days');
    expect(filters.companyIds, isEmpty);
    expect(filters.currency, isNull);
    expect(filters.taxBasis, 'excluding_tax');
    expect(filters.tax, 'excluding');
    expect(filters.available, isEmpty);
    expect(filters.canCombine, isFalse);

    expect(
      prefs.getStringList('premier.sales.ranking'),
      isNull,
      reason: 'the next reader finds the ranking pre-set to a question they never asked',
    );

    // And the three that are the handset's own, which must survive: being asked twice for
    // the same preference is how an app feels careless.
    expect(prefs.getString('premier.theme'), 'dark');
    expect(prefs.getString('premier.locale'), 'en');
    expect(prefs.getBool('premier.biometric'), isTrue);
    expect(prefs.getString('premier.server_base'), isNotNull);
  }

  test('a deliberate sign-out takes the scope, the views and the exports', () async {
    final session = await aSession();

    await session.auth.signOut();

    expectEverythingSessionScopedIsGone(session.filters, await SharedPreferences.getInstance());
    expect(Directory('${cache.path}/exports').existsSync(), isFalse);
    expect(session.store.token, isNull);
    expect(session.store.deviceId, isNull, reason: 'the next sign-in registers afresh');
    expect(session.auth.stage, AuthStage.signedOut);
  });

  test('a token that quietly ran out ends the session just as completely', () async {
    // This is the path that ends most sessions on a phone, and it was the copy of the
    // teardown doing least: it cleared the token and the business words and stopped.
    final session = await aSession();
    expect(session.auth.stage, AuthStage.ready);

    session.server.meStatus = 401;
    await session.auth.refreshSession();

    expect(session.auth.stage, AuthStage.signedOut);
    expect(session.auth.lastError, 'expired');
    expectEverythingSessionScopedIsGone(session.filters, await SharedPreferences.getInstance());
    expect(
      Directory('${cache.path}/exports').existsSync(),
      isFalse,
      reason: 'an export is a snapshot of figures the next reader may not be entitled to',
    );
    expect(
      session.store.deviceId,
      isNotNull,
      reason: 'a session that ran out is not a handset that changed hands',
    );
  });

  test('a 401 noticed mid-screen tears the session down the same way', () async {
    // The client's own hook, which fires on any 401 from any endpoint rather than from
    // /auth/me. It cleared the token and the words and nothing else.
    final session = await aSession();
    session.server.meStatus = 401;

    await expectLater(session.auth.api.get('/dashboard'), throwsA(isA<Exception>()));
    // The hook's teardown is started without being awaited, so that the screen repaints at
    // once rather than waiting on the disk. Give it the turns of the loop it needs.
    for (var i = 0; i < 50; i++) {
      if ((await SharedPreferences.getInstance()).getStringList('premier.sales.ranking') == null) {
        break;
      }
      await Future<void>.delayed(const Duration(milliseconds: 10));
    }

    expect(session.auth.stage, AuthStage.signedOut);
    expect(session.filters.companyIds, isEmpty);
    expect(session.filters.currency, isNull);
    expect((await SharedPreferences.getInstance()).getStringList('premier.sales.ranking'), isNull);
  });

  test('reset puts every field back to the value it is declared with', () {
    final fresh = FiltersController();
    final defaults = fresh.signature;

    final used = FiltersController()
      ..setCustom(DateTime(2026, 1, 1), DateTime(2026, 1, 31))
      ..setCompanies({9})
      ..setCurrency('KWD')
      ..setTax('tax_only')
      ..setCanCombine(true);

    var notifications = 0;
    used.addListener(() => notifications++);
    used.reset();

    expect(used.signature, defaults);
    expect(used.customStart, isNull);
    expect(used.customEnd, isNull);
    expect(notifications, 1, reason: 'one teardown is one notification');
  });
}
