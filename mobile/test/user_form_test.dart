/// The form of an account: the pass over it says what is still missing and what is being changed, and what is sent is
/// what stands on it.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/models/user_admin.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/user_form_screen.dart';

import 'legal_papers.dart' show Reading;
import 'legal_screen.dart';

final _options = UserAdminOptions.from({
  'meta': {
    'roles': [
      {'id': 4, 'key': 'viewer', 'name': 'Viewer', 'name_ar': 'مطّلع'},
      {'id': 5, 'key': 'accountant', 'name': 'Accountant', 'name_ar': 'محاسب'},
    ],
    'companies': [
      {'id': 1, 'name': 'First Trading'},
      {'id': 2, 'name': 'Second Trading'},
    ],
  },
});

Future<LegalScreen> _open(WidgetTester tester, {Json? who}) => openLegalScreen(
  tester,
  LegalModule.overview,
  permissions: const ['admin.view', 'admin.manage_users'],
  page: (auth, filters) => UserFormScreen(
    auth: auth,
    options: _options,
    existing: who == null ? null : AdminUser.from(who),
  ),
  answers: {
    'POST /admin/users': (
      201,
      {
        'data': {'id': 9, 'name': 'Example colleague'},
      },
    ),
    'PATCH /admin/users/7': {
      'data': {'id': 7, 'name': 'Example colleague'},
    },
  },
);

Future<void> _write(WidgetTester tester, int at, String words) async {
  await tester.ensureVisible(find.byType(TextField).at(at));
  await tester.enterText(find.byType(TextField).at(at), words);
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('a new account is made of what stands on its pass', (tester) async {
    final page = await _open(tester);
    expect(page.says('A username or an e-mail address'), isTrue);

    await _write(tester, 0, 'Example colleague');
    await _write(tester, 1, 'colleague');
    await page.tap('Create the account');
    // Nothing to hand over yet, so nothing is made.
    expect(page.asked.where((one) => one.method == 'POST'), isEmpty);

    await _write(tester, 3, '1234');
    // Nobody becomes the owner because nobody chose: the role is asked for.
    expect(page.says('Choose a role'), isTrue);
    await page.tap('Create the account');
    expect(page.asked.where((one) => one.method == 'POST'), isEmpty);

    await page.tap('Role');
    await page.tap('Accountant');
    expect(page.says('Choose a role'), isFalse);
    await page.tap('Second Trading');
    await page.tap('Create the account');

    final sent = page.last('/admin/users').body as Json;
    expect(sent['name'], 'Example colleague');
    expect(sent['username'], 'colleague');
    expect(sent['password'], '1234');
    expect(sent['role_id'], 5);
    expect(sent['company_ids'], [2]);
  });

  testWidgets('what is being changed stands beside what it was', (tester) async {
    final page = await _open(
      tester,
      who: {
        'id': 7,
        'name': 'Example colleague',
        'username': 'colleague',
        'is_active': true,
        'role': {'id': 4, 'key': 'viewer', 'name': 'Viewer', 'name_ar': 'مطّلع'},
        'companies': [
          {'id': 1, 'name': 'First Trading'},
        ],
      },
    );
    expect(page.says('Before: '), isFalse);

    await page.tap('Role');
    await page.tap('Accountant');
    expect(page.says('Before: Viewer'), isTrue);

    await page.tap('Save');
    final sent = page.last('/admin/users/7').body as Json;
    expect(sent['role_id'], 5);
    expect(sent['company_ids'], [1]);
    expect(sent.containsKey('password'), isFalse);
  });
}
