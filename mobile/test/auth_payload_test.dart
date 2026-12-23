/// What the app actually puts on the wire when someone signs in or registers a handset.
///
/// Both of these were wrong at once, and nothing caught it: the backend tests posted the
/// field names the server wanted, and the app had no test for the body it built. So the app
/// sent `challenge` where the server requires `challenge_token` (every account with a second
/// factor was locked out) and `push_token`/`name` where it requires `token`/`device_name`
/// (no handset could register for push at all). The matching tests on the server side are in
/// backend/tests/Feature/Access/MobileClientContractTest.php; the pair is the contract.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/data/repositories.dart';
import 'package:premier_dashboard/models/records.dart';

void main() {
  _sessionUserTests();

  late List<http.Request> seen;
  late AuthRepository auth;

  setUp(() {
    seen = <http.Request>[];
    auth = AuthRepository(
      ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        inner: MockClient((request) async {
          seen.add(request);
          return http.Response(
            jsonEncode({'token': 'issued', 'id': 1}),
            200,
            headers: {'content-type': 'application/json'},
          );
        }),
      ),
    );
  });

  Map<String, dynamic> bodyOf(http.Request request) =>
      jsonDecode(request.body) as Map<String, dynamic>;

  group('sign-in', () {
    test('the two-factor exchange names the handle challenge_token', () async {
      await auth.twoFactor(challenge: 'a' * 64, code: '123456');

      final body = bodyOf(seen.single);
      expect(body['challenge_token'], 'a' * 64);
      expect(body.containsKey('challenge'), isFalse);
      expect(body['code'], '123456');
      // A code-only exchange must not also claim a recovery code: the endpoint validates
      // one against the other.
      expect(body.containsKey('recovery_code'), isFalse);
    });

    test('a recovery code is sent on its own, without an empty code beside it', () async {
      await auth.twoFactor(challenge: 'b' * 64, recoveryCode: 'ABCD-EFGH');

      final body = bodyOf(seen.single);
      expect(body['recovery_code'], 'ABCD-EFGH');
      expect(body.containsKey('code'), isFalse);
    });

    test('sign-in sends the device name the token will be labelled with', () async {
      await auth.signIn(email: 'owner@example.test', password: 'secret', deviceName: 'iPhone');

      expect(bodyOf(seen.single)['device_name'], 'iPhone');
    });
  });

  group('device registration', () {
    test('the push token is sent as token and the label as device_name', () async {
      await auth.registerDevice(
        name: "Owner's iPhone",
        platform: 'ios',
        pushToken: 'c' * 152,
        locale: 'ar',
        appVersion: '1.0.0',
        osVersion: '18.2',
        deviceModel: 'iPhone16,1',
      );

      final body = bodyOf(seen.single);
      expect(body['token'], 'c' * 152);
      expect(body['device_name'], "Owner's iPhone");
      expect(body['platform'], 'ios');
      // The push is written in the device's own language; the server has no other way to
      // know which that is.
      expect(body['locale'], 'ar');
      expect(body['app_version'], '1.0.0');
      expect(body['os_version'], '18.2');
      expect(body['device_model'], 'iPhone16,1');
      expect(body.containsKey('push_token'), isFalse);
      expect(body.containsKey('name'), isFalse);
    });

    test('optional details are left out rather than sent as null', () async {
      await auth.registerDevice(name: 'Pixel 9', platform: 'android', pushToken: 'd' * 152);

      final body = bodyOf(seen.single);
      expect(body.keys.toSet(), {'token', 'platform', 'device_name'});
    });
  });
}

/// And what the app makes of what comes back.
///
/// `/auth/me` answers `{user, server_time, demo_mode}` and `/auth/login` answers
/// `{token, user, ...}`; the model read `data` or the body root, found no `id`, and threw
/// `type 'Null' is not a subtype of type 'int'` before the first screen could draw. Nothing
/// caught it because no test ever handed the model a real answer — so this one is fed the
/// recorded response in tools/screens/fixtures/me.json, captured from the running backend.
void _sessionUserTests() {
  Map<String, dynamic> recordedMe() {
    final file = File('../tools/screens/fixtures/me.json');
    return jsonDecode(file.readAsStringSync()) as Map<String, dynamic>;
  }

  group('SessionUser from the server', () {
    test('counts what was given for one company while that company is what is on show', () {
      var onShow = <Set<int>>[];
      final reader = SessionUser.from({
        'user': {
          'id': 1,
          'name': 'Reader',
          'permissions': ['legal.view'],
          'company_permissions': {
            'tax.view_exposure': [7],
          },
        },
      }, onShow: () => onShow);

      // It opens the page, which then says for which company it stays closed.
      expect(reader.canSomewhere('tax.view_exposure'), isTrue);
      expect(reader.canSomewhere('tax.view_registrations'), isFalse);

      for (final (companies, counts) in [
        (<Set<int>>[], false),
        ([<int>{}, <int>{}], false),
        (
          [
            {7},
            <int>{},
          ],
          true,
        ),
        (
          [
            {7, 8},
            <int>{},
          ],
          false,
        ),
        (
          [
            {8},
            {7},
          ],
          true,
        ),
        (
          [
            {8},
            {7, 8},
          ],
          false,
        ),
      ]) {
        onShow = companies;
        expect(reader.can('tax.view_exposure'), counts, reason: '$companies');
        expect(reader.can('legal.view'), isTrue);
      }
    });

    test('reads the person out of the /auth/me envelope', () {
      final user = SessionUser.from(recordedMe());

      expect(user.id, greaterThan(0));
      expect(user.email, isNotEmpty);
      expect(user.permissions, contains('dashboard.view'));
      expect(user.companies, isNotEmpty);
      expect(user.roleName, isNotNull);
      // The account's language lives under `preferences`, not at the root.
      expect(user.locale, isNotNull);
    });

    test('reads the same person out of the /auth/login envelope', () {
      final me = recordedMe();
      final user = SessionUser.from({'token': 'issued', 'user': me['user'], 'contract': 1});

      expect(user.id, SessionUser.from(me).id);
      expect(user.permissions, SessionUser.from(me).permissions);
    });

    test('still reads a bare resource and a data envelope', () {
      final person = (recordedMe()['user'] as Map).cast<String, dynamic>();

      expect(SessionUser.from(person).id, person['id']);
      expect(SessionUser.from({'data': person}).id, person['id']);
    });
  });
}
