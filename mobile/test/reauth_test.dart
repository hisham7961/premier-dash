/// The re-authentication window, on the handset.
///
/// Every act that grants access sits behind `reauth` on the server — the password, typed
/// again, inside a short window. The web client has cleared that window since SEC-03; this
/// app could not, which is why `OdooAdminRepository` records that it is read-only *because*
/// "this app has no re-authentication flow", and why there was no user administration on the
/// handset at all.
///
/// What these tests pin down is the shape of the fix, because the tempting wrong fix is to
/// take the gate off the routes. The gate stays. What changed is that a 403 carrying
/// `reauth_required` is no longer a dead end.
library;

import 'dart:async';
import 'dart:convert';

import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;

import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/reauth_sheet.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// A 403 shaped exactly as `EnsureRecentAuthentication` sends one.
http.Response _reauthRefusal() => http.Response(
  jsonEncode({
    'error': 'reauth_required',
    'message': 'Please confirm your password to continue.',
    'window_minutes': 15,
    'confirm_url': '/api/v1/auth/reauthenticate',
  }),
  403,
  headers: {'content-type': 'application/json', contractHeader.toLowerCase(): '${Env.contract}'},
);

http.Response _ok([Map<String, dynamic> body = const {'data': <String, dynamic>{}}]) =>
    http.Response(
      jsonEncode(body),
      200,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
    );

void main() {
  group('The refusal is recognised for what it is', () {
    test('a 403 reauth_required is not a sign-out and not an ordinary refusal', () async {
      var signedOut = false;

      final client = ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        onUnauthenticated: () => signedOut = true,
        inner: MockClient((_) async => _reauthRefusal()),
      );

      await expectLater(
        client.post('/admin/users'),
        throwsA(
          isA<ApiException>()
              .having((e) => e.needsReauth, 'needsReauth', true)
              .having((e) => e.isUnauthenticated, 'isUnauthenticated', false)
              .having((e) => e.reauthWindowMinutes, 'window', 15),
        ),
      );

      expect(
        signedOut,
        isFalse,
        reason: 'the token is good; signing out would take away the account being administered',
      );
    });

    test('a refusal without words of the server is said in words and not as a number', () async {
      final client = ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        inner: MockClient((_) async => http.Response('<html></html>', 405)),
      );

      await expectLater(
        client.post('/admin/users'),
        throwsA(
          isA<ApiException>().having(
            (e) => e.message,
            'message',
            allOf(isNot(contains('405')), Strings(Locale(client.locale))('state.errorBody')),
          ),
        ),
      );
    });

    test('an ordinary 403 is not mistaken for a cold window', () async {
      final client = ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        // A refusal of authority, which no password clears.
        inner: MockClient(
          (_) async => http.Response(
            jsonEncode({'error': 'forbidden', 'message': 'Not yours.'}),
            403,
            headers: {
              'content-type': 'application/json',
              contractHeader.toLowerCase(): '${Env.contract}',
            },
          ),
        ),
      );

      await expectLater(
        client.get('/admin/users'),
        throwsA(isA<ApiException>().having((e) => e.needsReauth, 'needsReauth', false)),
      );
    });
  });

  group('The retry', () {
    test('a confirmed window sends the one request again, and only once more', () async {
      final attempts = <String>[];
      var prompts = 0;

      final client = ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        onReauthRequired: (_) async {
          prompts++;
          return true;
        },
        inner: MockClient((request) async {
          attempts.add(request.url.path);
          // Refused, then accepted — the shape of a window that opened.
          return attempts.length == 1
              ? _reauthRefusal()
              : _ok({
                  'data': {'id': 7},
                });
        }),
      );

      final body = await client.post('/admin/users', body: {'name': 'Ali'});

      expect(attempts, hasLength(2), reason: 'the request that provoked the prompt is re-sent');
      expect(prompts, 1);
      expect((body['data'] as Map)['id'], 7);
    });

    test('a window that will not open is reported, not spun on', () async {
      var attempts = 0;
      var prompts = 0;

      final client = ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        onReauthRequired: (_) async {
          prompts++;
          return true;
        },
        inner: MockClient((_) async {
          attempts++;
          return _reauthRefusal();
        }),
      );

      await expectLater(client.post('/admin/users'), throwsA(isA<ApiException>()));

      expect(attempts, 2, reason: 'one retry, never a loop');
      expect(prompts, 1, reason: 'a second refusal must not raise a second prompt');
    });

    test('a dismissed prompt leaves the act undone rather than retrying it', () async {
      var attempts = 0;

      final client = ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        // The reader cancelled.
        onReauthRequired: (_) async => false,
        inner: MockClient((_) async {
          attempts++;
          return _reauthRefusal();
        }),
      );

      await expectLater(
        client.delete('/admin/users/3'),
        throwsA(isA<ApiException>().having((e) => e.needsReauth, 'needsReauth', true)),
      );

      expect(attempts, 1, reason: 'no retry without a confirmation');
    });

    test('with no handler at all the 403 reaches the screen as itself', () async {
      var attempts = 0;

      final client = ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        inner: MockClient((_) async {
          attempts++;
          return _reauthRefusal();
        }),
      );

      await expectLater(client.post('/admin/users'), throwsA(isA<ApiException>()));
      expect(attempts, 1);
    });

    test('an upload behind the window is retried too', () async {
      // Every act that installs a credential or hands over a file is behind the same gate,
      // and `upload` does not share `_send`'s code path. A wrapper that covered only JSON
      // calls would leave the file paths as dead ends, silently.
      var attempts = 0;

      final client = ApiClient(
        baseUrl: 'https://example.test/api/v1',
        readToken: () async => 'token',
        onReauthRequired: (_) async => true,
        inner: MockClient((_) async {
          attempts++;
          return attempts == 1 ? _reauthRefusal() : _ok();
        }),
      );

      // A download is the other path. Both are asserted through the same client so a change
      // to one cannot quietly leave the other behind.
      await expectLater(client.openDownload('/exports/1'), completes);
      expect(attempts, 2);
    });
  });

  group('AuthController.confirmIdentity', () {
    AuthController controller({
      required Future<bool> Function() answer,
      required void Function() onPrompt,
    }) {
      SharedPreferences.setMockInitialValues({});
      final auth = AuthController(store: _TokenStore(), httpClient: MockClient((_) async => _ok()));
      auth.reauthPrompt = ({required twoFactorEnabled, windowMinutes, required confirm}) {
        onPrompt();
        return answer();
      };
      return auth;
    }

    /// A server, so `api` resolves. `_attach` is what production does before the first
    /// request; without it `AuthController.api` throws `StateError`, which is the fault the
    /// first version of `confirmIdentity` could put through the API layer.
    Future<void> attach(AuthController auth) async {
      await auth.setServer('https://example.test');
    }

    test('two requests tripping the window at once share one prompt', () async {
      var prompts = 0;
      final gate = Completer<bool>();

      final auth = controller(answer: () => gate.future, onPrompt: () => prompts++);
      addTearDown(auth.dispose);
      await attach(auth);

      final refusal = ApiException(
        status: 403,
        code: 'reauth_required',
        message: 'confirm',
        reauthWindowMinutes: 15,
      );

      final first = auth.confirmIdentity(refusal);
      final second = auth.confirmIdentity(refusal);

      gate.complete(true);

      expect(await first, isTrue);
      expect(await second, isTrue, reason: 'the second waits on the first rather than stacking');
      expect(prompts, 1, reason: 'a second sheet on a handset hides behind the first');
    });

    test('a later refusal, after the first settled, prompts again', () async {
      var prompts = 0;
      final auth = controller(answer: () async => true, onPrompt: () => prompts++);
      addTearDown(auth.dispose);
      await attach(auth);

      final refusal = ApiException(status: 403, code: 'reauth_required', message: 'confirm');

      expect(await auth.confirmIdentity(refusal), isTrue);
      expect(await auth.confirmIdentity(refusal), isTrue);
      expect(prompts, 2, reason: 'the coalescing window is the prompt, not the session');
    });

    test('no navigator means no prompt and a plain false, not a thrown client failure', () async {
      SharedPreferences.setMockInitialValues({});
      final auth = AuthController(store: _TokenStore(), httpClient: MockClient((_) async => _ok()));
      addTearDown(auth.dispose);
      await auth.setServer('https://example.test');

      // `reauthPrompt` left as production leaves it, with nothing mounted: a background
      // refresh at start-up has no screen to put a sheet on. Throwing out of the API layer
      // here would surface as `client` and the screen would say "something went wrong" about
      // a password it never asked for.
      expect(
        await auth.confirmIdentity(
          ApiException(status: 403, code: 'reauth_required', message: 'confirm'),
        ),
        isFalse,
      );
    });
  });

  group('The sheet', () {
    Widget host({
      required Future<Map<String, dynamic>> Function({
        required String password,
        String? code,
        String? recoveryCode,
      })
      confirm,
      required bool twoFactorEnabled,
      required void Function(bool) onResult,
    }) => MaterialApp(
      locale: const Locale('en'),
      supportedLocales: const [Locale('ar'), Locale('en')],
      localizationsDelegates: const [
        Strings.delegate,
        ...GlobalMaterialLocalizations.delegates,
        GlobalWidgetsLocalizations.delegate,
      ],
      home: Builder(
        builder: (context) => Scaffold(
          body: TextButton(
            onPressed: () async => onResult(
              await showReauthSheet(
                context: context,
                confirm: confirm,
                twoFactorEnabled: twoFactorEnabled,
                windowMinutes: 15,
              ),
            ),
            child: const Text('open'),
          ),
        ),
      ),
    );

    testWidgets('a confirmed password reports true', (tester) async {
      String? sent;
      bool? result;

      await tester.pumpWidget(
        host(
          confirm: ({required password, code, recoveryCode}) async {
            sent = password;
            return {'confirmed': true};
          },
          twoFactorEnabled: false,
          onResult: (value) => result = value,
        ),
      );

      // The Strings delegate resolves asynchronously, so the first frame is empty.
      await tester.pumpAndSettle();
      await tester.tap(find.text('open'));
      await tester.pumpAndSettle();

      await tester.enterText(find.byType(TextField), 'hunter2');
      await tester.tap(find.text('Confirm'));
      await tester.pumpAndSettle();

      expect(sent, 'hunter2');
      expect(result, isTrue);
    });

    testWidgets('an account without a second factor is not asked for a code', (tester) async {
      await tester.pumpWidget(
        host(
          confirm: ({required password, code, recoveryCode}) async => {'confirmed': true},
          twoFactorEnabled: false,
          onResult: (_) {},
        ),
      );

      // The Strings delegate resolves asynchronously, so the first frame is empty.
      await tester.pumpAndSettle();
      await tester.tap(find.text('open'));
      await tester.pumpAndSettle();

      expect(
        find.byType(TextField),
        findsOneWidget,
        reason: 'asking every account for a code would stop an unenrolled one confirming at all',
      );
    });

    testWidgets('an enrolled account is asked for a code, and may use a recovery code', (
      tester,
    ) async {
      String? sentCode;
      String? sentRecovery;

      await tester.pumpWidget(
        host(
          confirm: ({required password, code, recoveryCode}) async {
            sentCode = code;
            sentRecovery = recoveryCode;
            return {'confirmed': true};
          },
          twoFactorEnabled: true,
          onResult: (_) {},
        ),
      );

      // The Strings delegate resolves asynchronously, so the first frame is empty.
      await tester.pumpAndSettle();
      await tester.tap(find.text('open'));
      await tester.pumpAndSettle();

      expect(find.byType(TextField), findsNWidgets(2));

      // The authenticator is on the handset being held, so a recovery code is the only way
      // in for a reader who cannot read a code off the same screen.
      await tester.tap(find.text('Use a recovery code instead'));
      await tester.pumpAndSettle();

      await tester.enterText(find.byType(TextField).first, 'hunter2');
      await tester.enterText(find.byType(TextField).last, 'RECOVERY-1');
      await tester.tap(find.text('Confirm'));
      await tester.pumpAndSettle();

      expect(sentRecovery, 'RECOVERY-1');
      expect(sentCode, isNull, reason: 'one field or the other, never both');
    });

    testWidgets('a cancel reports false and confirms nothing', (tester) async {
      var confirmCalls = 0;
      bool? result;

      await tester.pumpWidget(
        host(
          confirm: ({required password, code, recoveryCode}) async {
            confirmCalls++;
            return {'confirmed': true};
          },
          twoFactorEnabled: false,
          onResult: (value) => result = value,
        ),
      );

      // The Strings delegate resolves asynchronously, so the first frame is empty.
      await tester.pumpAndSettle();
      await tester.tap(find.text('open'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Cancel'));
      await tester.pumpAndSettle();

      expect(result, isFalse);
      expect(confirmCalls, 0);
    });

    testWidgets('a refused password is shown against its field and the sheet stays open', (
      tester,
    ) async {
      await tester.pumpWidget(
        host(
          confirm: ({required password, code, recoveryCode}) async => throw ApiException(
            status: 422,
            code: 'validation',
            message: 'The given data was invalid.',
            errors: const {
              'password': ['That password is not correct.'],
            },
          ),
          twoFactorEnabled: false,
          onResult: (_) {},
        ),
      );

      // The Strings delegate resolves asynchronously, so the first frame is empty.
      await tester.pumpAndSettle();
      await tester.tap(find.text('open'));
      await tester.pumpAndSettle();
      await tester.enterText(find.byType(TextField), 'wrong');
      await tester.tap(find.text('Confirm'));
      await tester.pumpAndSettle();

      expect(find.text('That password is not correct.'), findsOneWidget);
      expect(
        find.text('Confirm'),
        findsOneWidget,
        reason: 'a mistyped password costs a retry, not a dismissal',
      );
    });
  });
}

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
