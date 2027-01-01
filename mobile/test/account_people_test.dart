/// Accounts and the people behind them, as the phone shows it: who cannot be the second person and
/// why, whether the person was told, whose password somebody still signs in with, and what is told by
/// voice beside a link.
library;

import 'package:flutter/widgets.dart' show Container, Locale;
import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/ui/kit/tile.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/recoveries_screen.dart';
import 'package:premier_dashboard/ui/screens/recovery_screen.dart';
import 'package:premier_dashboard/ui/screens/users_screen.dart';
import 'package:premier_dashboard/ui/screens/way_back_screens.dart';

import 'legal_screen.dart';

Json said(String code, String en, String ar) => {'code': code, 'en': en, 'ar': ar};

Json recovery([Json over = const {}]) => {
  'id': 5,
  'account': {'id': 9, 'name': 'Example colleague', 'signs_in_as': 'colleague', 'is_owner': false},
  'state': said('waiting', 'Waits for a second person', 'بانتظار شخص ثانٍ'),
  'is_open': true,
  'opened_by': 'Example administrator',
  'opened_at': '2026-12-22T09:00:00Z',
  'usable_from': '2026-12-22T11:00:00Z',
  'stands_until': '2026-12-23T09:00:00Z',
  'ended_at': null,
  'ended_by': null,
  'identity': {
    'method': said('recognised', 'Recognised', 'عُرف'),
    'channel': said('video_call', 'On a call', 'في مكالمة'),
    'checked': 'Seen on a call',
  },
  'reason': 'The telephone was lost',
  'password_mode': said('confirm', 'Keeps the password', 'تبقى كلمة المرور'),
  'second_person_because': [said('administers', 'They administer the platform.', 'يدير المنصة.')],
  'link': {'made': 0, 'at_most': 5, 'expires_at': null},
  'may': {'make_link': false, 'withdraw': true, 'answer': true, 'agree': true},
  'no_agreement_because': null,
  'no_link_because': null,
  'digest': 'a' * 64,
  'steps': <Json>[],
  ...over,
};

Json account(int id, String name, [Json over = const {}]) => {
  'id': id,
  'name': name,
  'username': 'colleague-$id',
  'email': null,
  'sign_in_identifier': 'colleague-$id',
  'is_owner': false,
  'is_active': true,
  'is_deactivated': false,
  'must_change_password': false,
  'two_factor_enabled': false,
  'role': {'id': 2, 'key': 'manager', 'name': 'Manager', 'name_ar': 'مدير'},
  'companies': <Json>[],
  'permission_overrides': <Json>[],
  ...over,
};

Future<LegalScreen> openPeople(
  WidgetTester tester,
  List<Json> people, {
  Map<String, Object> answers = const {},
  String locale = 'en',
}) => openLegalScreen(
  tester,
  LegalModule.overview,
  locale: locale,
  permissions: const ['admin.view', 'admin.manage_users'],
  page: (auth, filters) => UsersScreen(auth: auth),
  answers: {
    '/admin/users': {
      'data': people,
      'meta': {
        'roles': <Json>[],
        'companies': <Json>[],
        'password_policy': {'min_length': 4},
      },
    },
    ...answers,
  },
);

void main() {
  /// The page of one recovery. [made] is the answer to whoever makes its link, who gives the password
  /// and a code before that.
  Future<LegalScreen> openRecovery(
    WidgetTester tester,
    Json row, {
    String locale = 'en',
    Json made = const {},
  }) => openLegalScreen(
    tester,
    LegalModule.overview,
    locale: locale,
    permissions: const ['admin.view', 'admin.recover_accounts'],
    page: (auth, filters) {
      auth.reauthPrompt = ({required twoFactorEnabled, windowMinutes, required confirm}) async =>
          true;

      return RecoveryScreen(auth: auth, id: 5);
    },
    answers: {
      '/admin/recoveries/5': {'data': row},
      'POST /admin/recoveries/5/link': {
        'data': {
          ...row,
          'link': {'made': 1, 'at_most': 5, 'expires_at': '2026-12-22T12:00:00Z'},
        },
        'meta': {
          'link': 'https://fixtures.test/recover#a-word',
          'note': 'Give it to them yourself.',
          'note_ar': 'سلّمه بنفسك.',
          ...made,
        },
      },
    },
  );

  Json ready([Json over = const {}]) => recovery({
    'state': said('ready', 'Ready for a link', 'جاهزة لإنشاء رابط'),
    'digest': null,
    'may': {'make_link': true, 'withdraw': true, 'answer': false, 'agree': false},
    ...over,
  });

  testWidgets('somebody whose account the opener made reads why, and can still say no', (
    tester,
  ) async {
    final theirs = await openRecovery(
      tester,
      recovery({
        'may': {'make_link': false, 'withdraw': true, 'answer': true, 'agree': false},
        'no_agreement_because': said(
          'they_made_your_account',
          'Your account was made by somebody who asked for this.',
          'أنشأ حسابك شخص طلب هذا.',
        ),
      }),
    );
    expect(theirs.says('Your account was made by somebody who asked for this.'), isTrue);
    expect(theirs.says('You can answer this. Agree only if'), isFalse);
    expect(find.text('Agree'), findsNothing);
    expect(find.text('Do not agree'), findsOneWidget);

    final anybody = await openRecovery(tester, recovery());
    expect(anybody.says('You can answer this. Agree only if'), isTrue);
    expect(find.text('Agree'), findsOneWidget);
  });

  testWidgets('once somebody else would have to agree, it says so and not when the link works', (
    tester,
  ) async {
    Json issued([Json over = const {}]) => recovery({
      'state': said('issued', 'Link given out', 'أُعطي الرابط'),
      'link': {'made': 1, 'at_most': 5, 'expires_at': '2099-01-01T10:00:00Z'},
      'may': {'make_link': true, 'withdraw': true, 'answer': false, 'agree': false},
      'digest': null,
      'no_longer_good_because': null,
      ...over,
    });

    final good = await openRecovery(tester, issued());
    expect(good.says('The link works now and until'), isTrue);
    expect(good.says('Has to be finished by'), isTrue);

    final gone = await openRecovery(
      tester,
      issued({
        'may': {'make_link': false, 'withdraw': true, 'answer': false, 'agree': false},
        'no_longer_good_because': said(
          'takes_two_people_now',
          'Since the recovery was opened, this account has come to need a second person.',
          'أصبح هذا الحساب يحتاج إلى موافقة شخص ثانٍ.',
        ),
      }),
    );
    expect(gone.says('this account has come to need a second person.'), isTrue);
    expect(gone.says('The link works'), isFalse);
    expect(find.text('Withdraw the recovery'), findsOneWidget);

    // Before anybody answered, what runs out is their time to do it.
    final waiting = await openRecovery(tester, recovery());
    expect(waiting.says('Has to be agreed to by'), isTrue);
    expect(waiting.says('Has to be finished by'), isFalse);
  });

  testWidgets(
    'the list says whose password somebody still signs in with, and the form what it means',
    (tester) async {
      final page = await openPeople(tester, [
        account(9, 'Example colleague', {
          'made_by': 'Example owner',
          'password_given_by': 'Example owner',
        }),
        account(10, 'Another colleague'),
      ]);
      expect(
        page.lines.where((line) => line.contains('Signs in with a password from')),
        hasLength(1),
      );

      await page.tap('Example colleague');
      await page.tap('Set a password');
      expect(page.says('they cannot be the second one beside you until they have chosen'), isTrue);
    },
  );

  testWidgets('the fields of a password begin where its page begins', (tester) async {
    for (final (locale, open) in [('en', 'Set a password'), ('ar', 'تعيين كلمة مرور')]) {
      final page = await openPeople(tester, [account(9, 'Example colleague')], locale: locale);
      await page.tap('Example colleague');
      await page.tap(open);

      final fields = find.byWidgetPredicate(
        (one) => one is Container && one.constraints?.minHeight == 50,
      );
      final tile = tester.getRect(
        find.ancestor(of: fields.first, matching: find.byType(Tile)).first,
      );
      expect(fields, findsNWidgets(4), reason: locale);
      if (locale == 'ar') {
        expect(tile.right - tester.getRect(fields.last).right, lessThan(30));
      } else {
        expect(tester.getRect(fields.first).left - tile.left, lessThan(30));
      }
    }
  });

  testWidgets('a link that takes a new password is shown with digits that go by voice', (
    tester,
  ) async {
    for (final (locale, make, title, note) in [
      ('en', 'Make the link', 'Six digits to tell them by voice', 'Tell them these on a call.'),
      ('ar', 'إنشاء الرابط', 'ستة أرقام تقولها له شفهياً', 'قلها له في مكالمة.'),
    ]) {
      final page = await openRecovery(
        tester,
        ready(),
        locale: locale,
        made: const {
          'spoken_number': '482 715',
          'spoken_note': 'Tell them these on a call.',
          'spoken_note_ar': 'قلها له في مكالمة.',
        },
      );

      await page.tap(make);
      expect(page.says(title), isTrue, reason: locale);
      expect(page.says('482 715'), isTrue, reason: locale);
      expect(page.says(note), isTrue, reason: locale);
      expect(page.driftingFigures(), isEmpty, reason: locale);
    }
  });

  testWidgets('it says whether the person was told, and asks to call them where they were not', (
    tester,
  ) async {
    final untold = <String, dynamic>{
      ...said(
        'no_way',
        'None. No service that is connected here reaches them.',
        'لا يوجد. لا تصل إليه أي خدمة موصولة هنا.',
      ),
      'at': null,
      'ask': said(
        'call_them',
        'Call them on the number already on record.',
        'اتصل به على الرقم المسجّل لدينا من قبل.',
      ),
    };
    final sent = <String, dynamic>{
      ...said('sent', 'Sent by e-mail', 'أُرسل بالبريد الإلكتروني'),
      'at': '2026-12-22T09:01:00Z',
      'ask': null,
    };

    final waiting = await openRecovery(tester, recovery({'person_told': untold}));
    expect(waiting.says('Tell them yourself'), isTrue);
    expect(waiting.says('Call them on the number already on record.'), isTrue);
    expect(waiting.says('Notice outside the platform'), isTrue);
    expect(waiting.says('None. No service that is connected here reaches them.'), isTrue);

    final told = await openRecovery(tester, ready({'person_told': sent}), locale: 'ar');
    expect(told.says('إشعار خارج المنصة'), isTrue);
    expect(told.says('أُرسل بالبريد الإلكتروني، '), isTrue);
    expect(told.says('أخبره بنفسك'), isFalse);
    expect(told.driftingFigures(), isEmpty);

    // Beside the link too, which is where whoever opened the recovery is then.
    final made = await openRecovery(tester, ready({'person_told': untold}));
    await made.tap('Make the link');
    expect(find.text('Tell them yourself'), findsNWidgets(2));
  });

  testWidgets('whoever has no second factor of their own is led to the page that sets one up', (
    tester,
  ) async {
    final page = await openLegalScreen(
      tester,
      LegalModule.overview,
      permissions: const ['admin.view', 'admin.recover_accounts'],
      page: (auth, filters) => RecoveriesScreen(auth: auth),
      answers: {
        '/admin/recoveries': {
          'data': <Json>[],
          'meta': {
            'has_second_factor': false,
            'others_who_can': 2,
            'terms': {'wait_minutes': 60, 'wait_minutes_privileged': 1440, 'may_change': false},
          },
        },
        '/auth/sessions': {'data': <Json>[]},
      },
    );

    await page.tap('Set it up');
    expect(page.says('Enable two-factor authentication'), isTrue);
  });

  testWidgets('whoever chooses a new password gives the digits they were told with it', (
    tester,
  ) async {
    var times = 0;
    late final Uri here;
    final page = await openLegalScreen(
      tester,
      LegalModule.overview,
      page: (auth, filters) {
        here = Uri.parse(auth.serverBase!);

        return WayBackScreen(auth: auth);
      },
      answers: {
        'POST /auth/recovery/look': {
          'data': {
            'name': 'Example colleague',
            'signs_in_as': 'colleague',
            'locale': 'en',
            'password_mode': 'set',
            'password_policy': {'min_length': 8},
            'works_now': true,
            'usable_from': '2026-12-22T09:00:00Z',
            'expires_at': '2026-12-22T10:00:00Z',
          },
        },
        'POST /auth/recovery/begin': (Asked _) => times++ == 0
            ? (
                422,
                {
                  'message': 'Nothing was changed.',
                  'message_ar': 'لم يتغير شيء.',
                  'problems': ['spoken_number_wrong'],
                  'details': [
                    said(
                      'spoken_number_wrong',
                      'These six digits do not go with this link.',
                      'هذه الأرقام الستة لا تخص هذا الرابط.',
                    ),
                  ],
                },
              )
            : {
                'data': {
                  'session': 'what-goes-on',
                  'name': 'Example colleague',
                  'secret': 'JBSWY3DPEHPK3PXP',
                  'otpauth_uri': 'otpauth://totp/x',
                  'expires_at': '2026-12-22T09:20:00Z',
                },
              },
      },
    );

    await page.enter('The link you were given', '${here.origin}/recover#the-word');
    await page.tap('Continue');
    expect(page.says('They do not come with the link.'), isTrue);

    // It does not go on without them.
    await page.enter('New password', 'Quite-Another-Horse-7!');
    await page.enter('The same password again', 'Quite-Another-Horse-7!');
    await page.tap('Continue');
    expect(page.asked.where((one) => one.path == '/auth/recovery/begin'), isEmpty);

    await page.enter('The six digits you were told', '000 000');
    await page.tap('Continue');
    expect(page.says('These six digits do not go with this link.'), isTrue);

    await page.enter('The six digits you were told', '482 715');
    await page.tap('Continue');
    expect(page.says('Add this account to the authenticator app'), isTrue);
    expect(page.asked.last.body, {
      'token': 'the-word',
      'password': 'Quite-Another-Horse-7!',
      'password_confirmation': 'Quite-Another-Horse-7!',
      'spoken_number': '482 715',
    });
  });

  for (final locale in ['en', 'ar']) {
    testWidgets(
      'with the switched-off accounts in the list it says what becomes of them ($locale)',
      (tester) async {
        final page = await openPeople(tester, [account(9, 'Example colleague')], locale: locale);
        final strings = Strings(Locale(locale));
        expect(page.says(strings('users.showDeactivatedHint')), isFalse);

        await page.tap(strings('users.showDeactivated'));
        expect(page.says(strings('users.showDeactivatedHint')), isTrue);
      },
    );
  }

  testWidgets('an account that is brought back comes with a password, which is shown once', (
    tester,
  ) async {
    final page = await openPeople(
      tester,
      [
        account(9, 'Example colleague', {'is_active': false, 'is_deactivated': true}),
      ],
      answers: {
        'POST /admin/users/9/restore': {
          'data': account(9, 'Example colleague'),
          'meta': {'temporary_password': 'Kd4-uQ!z82mm-Ex'},
        },
      },
    );

    // What can be done with somebody stands under their name.
    await page.tap('Example colleague');
    await page.tap('Restore');
    expect(page.says('The account of Example colleague is open again'), isTrue);
    expect(find.text('Kd4-uQ!z82mm-Ex'), findsOneWidget);
    expect(page.says('It is shown once and cannot be retrieved again.'), isTrue);

    await page.tap('Close');
    expect(find.text('Kd4-uQ!z82mm-Ex'), findsNothing);
  });
}
