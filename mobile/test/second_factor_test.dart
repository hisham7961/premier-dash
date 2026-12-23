/// Somebody's own second factor on the phone: switched on with the password and a code from the new
/// authenticator, replaced and switched off with both, and the devices the account is signed in on.
library;

import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/platform/authenticator_app.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/second_factor_screen.dart';

import 'legal_screen.dart';

const codes = ['AAAAA-11111', 'BBBBB-22222', 'CCCCC-33333'];
const key = 'otpauth://totp/Example:person?secret=ABCDEFGH23456789';

List<Json> devices() => [
  {
    'id': 4,
    'name': 'This telephone',
    'created_at': '2026-12-22T08:00:00Z',
    'last_used_at': '2026-12-22T09:00:00Z',
    'current': true,
  },
  {
    'id': 7,
    'name': 'An old laptop',
    'created_at': '2026-11-02T08:00:00Z',
    'last_used_at': null,
    'current': false,
  },
];

void main() {
  /// The page as the server last left the account in [held].
  Future<LegalScreen> open(
    WidgetTester tester,
    Json held, {
    Map<String, Object> answers = const {},
    String locale = 'en',
  }) => openLegalScreen(
    tester,
    LegalModule.overview,
    locale: locale,
    page: (auth, filters) => SecondFactorScreen(auth: auth),
    answers: {
      '/auth/me': (Asked _) => {
        'data': {
          ...signedIn(locale: locale)['data'] as Json,
          'security': {...held},
        },
      },
      '/auth/sessions': {'data': devices()},
      ...answers,
    },
  );

  Json said(String field, String words) => {
    'message': words,
    'errors': {
      field: [words],
    },
  };

  testWidgets('it is switched on with the password first and then a code', (tester) async {
    final held = <String, dynamic>{'two_factor_enabled': false};
    final handed = <Object?>[];
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(AuthenticatorApp.channel, (
      call,
    ) async {
      handed.add(call.arguments);

      return handed.length > 1;
    });
    String? copied;
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (
      call,
    ) async {
      if (call.method == 'Clipboard.setData') copied = (call.arguments as Map)['text'] as String;

      return null;
    });

    final page = await open(
      tester,
      held,
      answers: {
        'POST /auth/two-factor/begin': (Asked asked) =>
            (asked.body! as Json)['current_password'] == 'my password'
            ? {'secret': 'ABCDEFGH23456789', 'otpauth_uri': key}
            : (422, said('current_password', 'That password is not correct.')),
        'POST /auth/two-factor/confirm': (Asked asked) {
          if ((asked.body! as Json)['code'] != '012345') {
            return (422, said('code', 'That code is not correct.'));
          }
          held.addAll({'two_factor_enabled': true, 'recovery_codes_left': 8});

          return {'recovery_codes': codes};
        },
      },
    );
    expect(page.says('Signing in takes your password alone.'), isTrue);

    await page.tap('Enable two-factor authentication');
    await page.tap('Continue');
    expect(page.asked.where((one) => one.method == 'POST'), isEmpty);

    await page.enter('Current password', 'not it');
    await page.tap('Continue');
    expect(page.says('That password is not correct.'), isTrue);

    await page.enter('Current password', 'my password');
    await page.tap('Continue');
    expect(find.text('ABCD EFGH 2345 6789'), findsOneWidget);

    await page.tap('Copy the key');
    expect(copied, 'ABCDEFGH23456789');
    await page.tap('Open the app on this phone');
    expect(page.says('No app on this phone takes the key.'), isTrue);
    await page.tap('Open the app on this phone');
    expect(page.says('No app on this phone takes the key.'), isFalse);
    expect(handed, [key, key]);

    await page.enter('The code the app shows', '999999');
    await page.tap('Switch it on');
    expect(page.says('That code is not correct.'), isTrue);

    await page.enter('The code the app shows', '012 345');
    await page.tap('Switch it on');
    for (final code in codes) {
      expect(find.text(code), findsOneWidget);
    }

    await page.tap('I have kept them');
    expect(page.says('You have not copied the codes.'), isTrue);
    await page.tap('Copy the codes');
    expect(copied, codes.join('\n'));
    await page.tap('I have kept them');
    expect(find.text(codes.first), findsNothing);
    expect(page.says('You have 8 recovery codes left.'), isTrue);
  });

  testWidgets('new codes and switching it off take the password and the second factor', (
    tester,
  ) async {
    final held = <String, dynamic>{'two_factor_enabled': true, 'recovery_codes_left': 0};
    final page = await open(
      tester,
      held,
      answers: {
        'POST /auth/two-factor/recovery-codes': {'recovery_codes': codes},
        'DELETE /auth/two-factor': (
          423,
          {
            'message': 'Too many login attempts. Please try again in 900 seconds.',
            'message_ar': 'محاولات دخول كثيرة. حاول مرة أخرى بعد 900 ثانية.',
            'error': 'account_locked',
          },
        ),
      },
    );
    expect(page.says('You have no recovery code left.'), isTrue);

    await page.tap('Make new recovery codes');
    await page.enter('Current password', ' my password ');
    await page.tap('Use a recovery code instead');
    await page.enter('Recovery code', 'XXXXX-YYYYY');
    await page.tap('Make new codes');
    expect(page.asked.lastWhere((one) => one.method == 'POST').body, {
      'current_password': ' my password ',
      'recovery_code': 'XXXXX-YYYYY',
    });
    await page.tap('Copy the codes');
    await page.tap('I have kept them');

    await page.tap('Switch it off');
    await page.enter('Current password', 'my password');
    await page.enter('Authenticator code', '123 456');
    await page.tap('Switch it off');
    expect(page.asked.lastWhere((one) => one.method == 'DELETE').body, {
      'current_password': 'my password',
      'code': '123456',
    });
    expect(page.says('Too many login attempts. Please try again in 900 seconds.'), isTrue);
  });

  testWidgets('a device nobody knows is signed out from the list', (tester) async {
    final standing = devices();
    final page = await open(
      tester,
      {'two_factor_enabled': true, 'recovery_codes_left': 1},
      answers: {
        '/auth/sessions': (Asked _) => {'data': standing},
        'DELETE /auth/sessions/7': (Asked _) {
          standing.removeLast();

          return {'message': 'Session revoked.'};
        },
      },
    );
    expect(page.says('You have one recovery code left.'), isTrue);
    expect(page.says('This device'), isTrue);

    await page.tap('Sign out');
    expect(page.asked.any((one) => one.path == '/auth/sessions/7'), isTrue);
    expect(page.says('An old laptop'), isFalse);
  });

  testWidgets('and all of it in Arabic', (tester) async {
    final page = await open(tester, {
      'two_factor_enabled': true,
      'recovery_codes_left': 3,
    }, locale: 'ar');

    expect(page.says('بقيت لديك 3 رموز استرداد.'), isTrue);
    expect(page.says('هذا الجهاز'), isTrue);
    expect(page.driftingFigures(), isEmpty);
  });
}
