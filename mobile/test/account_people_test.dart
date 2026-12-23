/// Accounts and the people behind them, as the phone shows it: who cannot be the second person and
/// why, and whose password somebody still signs in with.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/recovery_screen.dart';
import 'package:premier_dashboard/ui/screens/users_screen.dart';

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
}) => openLegalScreen(
  tester,
  LegalModule.overview,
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
  Future<LegalScreen> openRecovery(WidgetTester tester, Json row) => openLegalScreen(
    tester,
    LegalModule.overview,
    permissions: const ['admin.view', 'admin.recover_accounts'],
    page: (auth, filters) => RecoveryScreen(auth: auth, id: 5),
    answers: {
      '/admin/recoveries/5': {'data': row},
    },
  );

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

      await tester.tap(find.byTooltip('Show menu').first);
      await page.settle();
      await page.tap('Set a password');
      expect(page.says('they cannot be the second one beside you until they have chosen'), isTrue);
    },
  );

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

    await tester.tap(find.byTooltip('Show menu').first);
    await page.settle();
    await page.tap('Restore');
    expect(page.says('The account of Example colleague is open again'), isTrue);
    expect(find.text('Kd4-uQ!z82mm-Ex'), findsOneWidget);
    expect(page.says('It is shown once and cannot be retrieved again.'), isTrue);

    await page.tap('Close');
    expect(find.text('Kd4-uQ!z82mm-Ex'), findsNothing);
  });
}
