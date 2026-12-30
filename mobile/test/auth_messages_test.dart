/// What the app tells the owner when it cannot sign them in.
///
/// Three failures reached the same sentence — "Those details were not accepted." — and only
/// one of them was about the details. A dead connection, a 25-second timeout and a 503 all
/// produced it, so an owner on a train was told their password was wrong. An expired session
/// produced no sentence at all: the dashboard simply became the login screen, with nothing
/// said about why.
///
/// `lastError` is read by three screens. Two held byte-identical switches and the third
/// printed the value itself, so a sentinel invented without a sentence to go with it would
/// have reached the reader as the bare word `offline`.
library;

import 'dart:convert';

import 'package:flutter/widgets.dart';
import 'package:http/http.dart' as http;
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/state/app_state.dart';

void main() {
  group('a failure the owner can act on', () {
    const en = Strings(Locale('en'));
    const ar = Strings(Locale('ar'));

    test('a dead connection does not say the details were refused', () {
      final offline = ApiException(status: 0, code: 'offline', message: 'Connection failed');

      expect(offline.isOffline, isTrue);
      expect(
        authErrorText(en.call, 'offline'),
        'No connection to the server. Your details were not sent.',
      );
      expect(authErrorText(en.call, 'offline'), isNot(authErrorText(en.call, 'failed')));
    });

    test('the 25-second timeout is the same status, so it gets the same sentence', () {
      // api_client throws status 0 with code 'timeout' when the deadline passes. The
      // sign-in path switches on status, not code, so a stalled request and a dead
      // connection are one case — and neither is a rejected credential.
      final timeout = ApiException(status: 0, code: 'timeout', message: 'Timed out');

      expect(timeout.isOffline, isTrue);
    });

    test('an expired session says it ended, rather than saying nothing', () {
      expect(authErrorText(en.call, 'expired'), 'Your session ended. Sign in again to continue.');
      expect(authErrorText(ar.call, 'expired'), 'انتهت جلستك. سجّل الدخول مرة أخرى للمتابعة.');
    });

    test('a server fault is not blamed on the owner', () {
      expect(
        authErrorText(en.call, 'unavailable'),
        'The server could not answer just now. Try again shortly.',
      );
      expect(authErrorText(en.call, 'unavailable'), isNot(authErrorText(en.call, 'failed')));
    });

    test('the sentences the app already had are unchanged', () {
      expect(authErrorText(en.call, 'failed'), 'Those details were not accepted.');
      expect(authErrorText(en.call, 'locked'), 'Too many attempts. Try again shortly.');
      expect(
        authErrorText(en.call, 'disabled'),
        'This account has been deactivated. Contact the administrator.',
      );
    });

    test('every sentinel has a sentence in both languages', () {
      // The defect this guards against is a sentinel added in one place and nowhere else:
      // `password_screen` prints whatever it is handed, so the bare word would be the
      // message. A key with no entry resolves to the key itself, which is the tell.
      for (final sentinel in const [
        'failed',
        'locked',
        'disabled',
        'inRecovery',
        'offline',
        'expired',
        'unavailable',
      ]) {
        for (final strings in [en, ar]) {
          final text = authErrorText(strings.call, sentinel);
          expect(text, isNotEmpty);
          expect(text, isNot(sentinel), reason: '$sentinel printed as itself');
          expect(text, isNot(startsWith('auth.')), reason: '$sentinel has no sentence');
        }
      }
    });

    test('a message the server wrote is passed through, not swallowed', () {
      // `changePassword` puts a field validation message here. It is already a sentence in
      // the reader's language, so resolving it would lose it.
      expect(
        authErrorText(en.call, 'The password must be at least 12 characters.'),
        'The password must be at least 12 characters.',
      );
    });

    test('what is kept closed says the reasons where the server lists them', () {
      const words = (
        en: 'You do not have access to this part of the books.',
        ar: 'هذا الجزء من الدفاتر ليس ضمن صلاحيتك.',
      );
      ApiException closed(String message, {bool listed = true}) => ApiException(
        status: 403,
        code: 'forbidden',
        message: message,
        details: [if (listed) words],
        payload: const {'message': 'Reasons are listed.', 'message_ar': 'الأسباب مذكورة أدناه.'},
      );

      expect(closed('الأسباب مذكورة أدناه.').whyClosed, words.ar);
      expect(closed('Reasons are listed.').whyClosed, words.en);
      expect(closed('Reasons are listed.', listed: false).whyClosed, 'Reasons are listed.');
    });

    test('nothing to report reads as nothing, not as a failure', () {
      expect(authErrorText(en.call, null), '');
      expect(authErrorText(en.call, ''), '');
    });
  });

  group('the two-factor step can be left', () {
    test('cancelling clears the challenge and returns to sign-in', () async {
      final auth = AuthController(store: _FakeStore(), httpClient: _IssuesAChallenge());
      addTearDown(auth.dispose);
      SharedPreferences.setMockInitialValues({});
      await auth.setServer('https://example.test');

      await auth.signIn(email: 'owner@example.test', password: 'x', deviceName: 'test');
      expect(auth.stage, AuthStage.twoFactor);
      expect(auth.twoFactorChallenge, 'challenge-token');

      auth.cancelTwoFactor();

      // Before this existed there was no way back: the screen is the app's whole `home:`,
      // so there is no route to pop and system back closes the app. On a deactivated
      // account verifying cannot succeed either, so there was no exit at all.
      expect(auth.stage, AuthStage.signedOut);
      expect(auth.twoFactorChallenge, isNull);
      expect(auth.lastError, isNull);
    });

    test('cancelling tells the screens to rebuild', () async {
      final auth = AuthController(store: _FakeStore(), httpClient: _IssuesAChallenge());
      addTearDown(auth.dispose);
      SharedPreferences.setMockInitialValues({});
      await auth.setServer('https://example.test');

      await auth.signIn(email: 'owner@example.test', password: 'x', deviceName: 'test');
      var told = 0;
      auth.addListener(() => told++);

      auth.cancelTwoFactor();

      expect(told, greaterThan(0));
    });
  });

  group('the way out of the two-factor step', () {
    test('the button that claimed to go back no longer claims it', () {
      const en = Strings(Locale('en'));
      const ar = Strings(Locale('ar'));

      // It toggles the recovery-code field. It never navigated anywhere, in either language.
      expect(en('auth.usePassword'), 'Use your authenticator code instead');
      expect(ar('auth.usePassword'), 'استخدام رمز تطبيق المصادقة بدلاً من ذلك');

      // And the label that does mean it now belongs to the control that does it.
      expect(en('auth.backToSignIn'), 'Back to sign in');
      expect(ar('auth.backToSignIn'), 'العودة لتسجيل الدخول');
    });
  });
}

class _FakeStore extends SecureStore {
  @override
  Future<String?> readToken() async => null;

  @override
  Future<void> writeToken(String token) async {}

  @override
  Future<void> clearToken() async {}

  @override
  Future<String?> readDeviceId() async => 'fixture-device';

  @override
  Future<void> writeDeviceId(String id) async {}
}

/// A server that asks for a second factor, so the controller reaches `AuthStage.twoFactor`
/// through its own sign-in path rather than through a hook added for the test.
class _IssuesAChallenge extends http.BaseClient {
  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    const body = '{"data":{"two_factor_required":true,"challenge_token":"challenge-token"}}';

    return http.StreamedResponse(
      Stream<List<int>>.value(utf8.encode(body)),
      200,
      headers: const {'content-type': 'application/json'},
    );
  }
}
