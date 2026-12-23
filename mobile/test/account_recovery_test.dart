/// Letting somebody back into their account, as this phone does it: what is confirmed before anything
/// is sent, and where the words that open an account may be.
library;

import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/data/recoveries_repository.dart';
import 'package:premier_dashboard/models/recovery.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  /// Everything that left the phone, in its order.
  late List<http.Request> sent;
  late Map<String, int> refusedOnce;
  late AuthController auth;

  setUp(() async {
    SharedPreferences.setMockInitialValues({});
    sent = [];
    refusedOnce = {};
    auth = AuthController(
      store: _Store(),
      httpClient: MockClient((request) async {
        sent.add(request);
        final status = refusedOnce.remove(request.url.path) ?? 200;

        return http.Response(
          jsonEncode(status == 200 ? {'data': <String, dynamic>{}} : {'message': 'No.'}),
          status,
          headers: {
            'content-type': 'application/json',
            contractHeader.toLowerCase(): '${Env.contract}',
          },
        );
      }),
    );
    await auth.setServer('https://example.test');
    auth.reauthPrompt = ({required twoFactorEnabled, windowMinutes, required confirm}) async {
      expect(twoFactorEnabled, isTrue, reason: 'a password alone lets nobody into an account');
      await confirm(password: 'a password', code: '123456');

      return true;
    };
  });

  tearDown(() => auth.dispose());

  List<String> paths() => [for (final one in sent) one.url.path.replaceFirst('/api/v1', '')];
  Future<void> makeLink() => auth.strongly(() => RecoveriesRepository(auth.api).makeLink(7));

  group('an act that lets somebody in', () {
    test('is confirmed before it is sent, each time it is done', () async {
      await makeLink();
      await makeLink();

      expect(paths(), [
        '/auth/reauthenticate',
        '/admin/recoveries/7/link',
        '/auth/reauthenticate',
        '/admin/recoveries/7/link',
      ]);
      expect(jsonDecode(sent.first.body), {
        'password': 'a password',
        'code': '123456',
        'strong': true,
      });
    });

    test('is not sent at all where nobody confirmed', () async {
      auth.reauthPrompt = ({required twoFactorEnabled, windowMinutes, required confirm}) async =>
          false;

      await expectLater(
        makeLink(),
        throwsA(isA<ApiException>().having((cause) => cause.code, 'code', 'not_confirmed')),
      );
      expect(sent, isEmpty);
    });

    test('that was turned away leaves its confirmation for the next try', () async {
      refusedOnce['/api/v1/admin/recoveries/7/link'] = 422;

      await expectLater(makeLink(), throwsA(isA<ApiException>()));
      await makeLink();

      expect(paths(), [
        '/auth/reauthenticate',
        '/admin/recoveries/7/link',
        '/admin/recoveries/7/link',
      ]);
    });
  });

  group('the words that open an account', () {
    test('travel in the body of a request and in no address', () async {
      final person = RecoveryRepository(auth.api);
      await person.look('the-link');
      await person.begin('the-link', 'a password', again: 'a password', number: '482 715');
      await person.enrolment('the-session');
      await person.finish('the-session', '123456');
      await person.stop(name: 'pat', password: 'a password', recoveryCode: 'ABCDE-12345');

      expect(sent, hasLength(5));
      for (final one in sent) {
        expect(one.method, 'POST');
        expect(one.url.query, isEmpty);
        expect(one.url.pathSegments.toSet().intersection({'the-link', 'the-session'}), isEmpty);
      }
      expect(jsonDecode(sent[1].body), {
        'token': 'the-link',
        'password': 'a password',
        'password_confirmation': 'a password',
        'spoken_number': '482 715',
      });
    });

    test('are read out of a link of this server and of no other', () {
      String? wrongIn(String pasted) => recoveryLink(pasted, auth.serverBase).wrong;

      expect(
        recoveryLink('For you: https://example.test/recover#abc ', auth.serverBase).word,
        'abc',
      );
      expect(wrongIn('https://elsewhere.test/recover#abc'), 'elsewhere');
      expect(wrongIn('https://example.test:8443/recover#abc'), 'elsewhere');
      expect(wrongIn('https://example.test/recover'), 'notALink');
      expect(wrongIn('https://example.test/invitation#abc'), 'notALink');
      expect(wrongIn('abc'), 'notALink');
    });

    test('are kept on this phone while they are good, and no longer', () async {
      String within(Duration time) => DateTime.now().add(time).toIso8601String();

      await auth.keepRecovery('the-session', until: within(const Duration(minutes: 20)));
      expect(await auth.keptRecovery(), 'the-session');

      await auth.keepRecovery('the-session', until: within(const Duration(minutes: -1)));
      expect(await auth.keptRecovery(), isNull);

      await auth.keepRecovery('the-session', until: within(const Duration(minutes: 20)));
      await auth.forgetRecovery();
      expect(await auth.keptRecovery(), isNull);
    });
  });
}

class _Store extends SecureStore {
  String? _recovery;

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

  @override
  Future<String?> readRecovery() async => _recovery;

  @override
  Future<void> writeRecovery(String kept) async => _recovery = kept;

  @override
  Future<void> clearRecovery() async => _recovery = null;
}
