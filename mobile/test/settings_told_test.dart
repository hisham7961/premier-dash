/// What the pages behind the settings have to say in the states the invented house does not have: why an act is not
/// offered, in which state an account is, what a part that could not be read still leaves said.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';

import 'package:premier_dashboard/models/papers.dart' show Json;
import 'package:premier_dashboard/models/user_admin.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/account_sync_screen.dart';
import 'package:premier_dashboard/ui/screens/comparison_screen.dart';
import 'package:premier_dashboard/ui/screens/data_quality_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/odoo_accounts_screen.dart';
import 'package:premier_dashboard/ui/screens/person_permissions_screen.dart';
import 'package:premier_dashboard/ui/screens/recovery_screen.dart';
import 'package:premier_dashboard/ui/screens/user_form_screen.dart';

import 'legal_screen.dart';

Future<LegalScreen> _open(
  WidgetTester tester,
  Widget Function(AuthController auth) page, {
  Map<String, Object> answers = const {},
  List<String> permissions = const ['admin.view', 'admin.manage_users'],
  Object? otherwise,
}) => openLegalScreen(
  tester,
  LegalModule.overview,
  permissions: permissions,
  page: (auth, filters) => page(auth),
  answers: answers,
  otherwise: otherwise,
);

const _failing = {
  'state': 'failing',
  'checked_at': '2026-12-31T08:00:00Z',
  'consecutive_failures': 3,
  'reason': {
    'title': {'en': 'The key was refused', 'ar': 'رُفض المفتاح'},
    'fix': {'en': 'Give it a new key.', 'ar': 'أعطه مفتاحاً جديداً.'},
  },
};

Json _account({Json health = _failing, Json host = const {}}) => {
  'id': 7,
  'name': 'Primary',
  'base_url': 'https://books.example.test',
  'is_active': true,
  'api_key': {'installed': true, 'days_remaining': 200},
  'host': {
    'host': 'books.example.test',
    'approved': true,
    'approved_by_a_person': true,
    'message': 'Approved.',
    'message_ar': 'تمت الموافقة.',
    ...host,
  },
  'health': health,
  'companies': <Json>[],
};

void main() {
  testWidgets('an edit that cannot be kept says everything that stands in its way', (tester) async {
    final page = await _open(
      tester,
      (auth) => UserFormScreen(
        auth: auth,
        options: UserAdminOptions.from(const {
          'meta': {'roles': <Json>[], 'companies': <Json>[]},
        }),
        existing: AdminUser.from(const {
          'id': 7,
          'name': 'Example colleague',
          'username': 'colleague',
          'is_active': true,
          'role': null,
          'companies': <Json>[],
        }),
      ),
    );
    expect(page.says('A role is needed.'), isTrue);
    expect(page.says('A full name is needed.'), isFalse);

    for (final (at, words) in const [(0, ''), (1, 'ab'), (2, 'nobody')]) {
      await tester.enterText(find.byType(TextField).at(at), words);
      await tester.pumpAndSettle();
    }
    expect(page.says('A full name is needed.'), isTrue);
    expect(page.says('A username needs at least three characters.'), isTrue);
    expect(page.says('That does not look like an e-mail address.'), isTrue);
  });

  testWidgets('what was decided for a person before they became an owner is still counted', (
    tester,
  ) async {
    for (final kept in [0, 2]) {
      final page = await _open(
        tester,
        (auth) => PersonPermissionsScreen(
          auth: auth,
          person: AdminUser.from(const {'id': 7, 'name': 'Example owner'}),
        ),
        answers: {
          '/admin/users/7/permissions': {
            'data': {
              'user': {'id': 7, 'name': 'Example owner', 'is_owner': true},
              'permissions': <Json>[],
              'reach': {'implicit': true},
            },
            'meta': {
              'counts': {'total': 9, 'held': 9, 'sensitive': 1, 'overridden': kept, 'conflicts': 0},
              'groups': <String>[],
            },
          },
          '/admin/users/who-decides': {
            'data': <Json>[],
            'meta': {'owners': <Json>[]},
          },
        },
      );
      expect(page.says('Decided for this person'), kept > 0);
    }
  });

  testWidgets('the state of an account is said in its word beside what was met', (tester) async {
    for (final (state, word) in const [('failing', 'Failing'), ('degraded', 'Degraded')]) {
      final health = {..._failing, 'state': state};
      final sync = await _open(
        tester,
        (auth) => AccountSyncScreen(auth: auth),
        answers: {
          '/admin/sync/status': {
            'data': {
              'connection': {
                'id': 7,
                'name': 'Primary',
                'is_active': true,
                'health_state': state,
                'health': health,
              },
              'accounts': <Json>[],
              'steps': <Json>[],
            },
          },
          '/admin/sync/invoice-lines': {'data': <String, dynamic>{}},
        },
      );
      expect(sync.says('The key was refused'), isTrue);
      expect(sync.says(word), isTrue);

      final accounts = await _open(
        tester,
        (auth) => OdooAccountsScreen(auth: auth),
        permissions: const ['admin.view', 'admin.odoo'],
        otherwise: const {'data': <String, dynamic>{}},
        answers: {
          '/admin/odoo': {
            'data': [_account(health: health)],
          },
        },
      );
      expect(accounts.says('The key was refused'), isTrue);
      expect(accounts.says(word), isTrue);
    }
  });

  testWidgets(
    'a host nobody reaches says so before it is opened, and an unread part where to act',
    (tester) async {
      final page = await _open(
        tester,
        (auth) => OdooAccountsScreen(auth: auth),
        permissions: const ['admin.view', 'admin.odoo'],
        otherwise: const {'data': <String, dynamic>{}},
        answers: {
          '/admin/odoo': {
            'data': [
              _account(
                host: {
                  'installation': {
                    'allowed': false,
                    'message': 'The server may not reach this host yet.',
                    'message_ar': 'لا يستطيع الخادم الوصول إلى هذا المضيف بعد.',
                  },
                },
              ),
            ],
          },
          '/admin/odoo/7/data': (403, <String, dynamic>{}),
        },
      );
      expect(page.says('The server may not reach this host yet.'), isTrue);
      expect(page.says('Nothing is added, changed or removed from this phone.'), isTrue);
    },
  );

  testWidgets('two figures that stand apart and agree say so, and how many agree is counted', (
    tester,
  ) async {
    Json row(String period, String odoo) => {
      'measure': 'sales_total',
      'company_id': 1,
      'company_name': 'Medical Supplies',
      'currency': 'KWD',
      'currency_decimals': 3,
      'period_start': period,
      'status': 'agrees',
      'odoo_value': odoo,
      'mirror_value': '10.000000',
    };
    for (final (odoo, isSaid) in const [('10.000000', false), ('10.000400', true)]) {
      final page = await _open(
        tester,
        (auth) => ComparisonScreen(auth: auth),
        permissions: const ['admin.view', 'admin.run_sync'],
        answers: {
          '/admin/reconciliation': {
            'data': {
              'account': {'id': 1, 'name': 'Primary', 'is_active': true},
              'accounts': <Json>[],
              'run': {'id': 4, 'state': 'complete', 'source_reads': 1},
              'measures': [
                {'key': 'sales_total', 'label': 'Sales totals', 'unit': 'money'},
              ],
              'summary': {'agrees': 1},
              'rows': [row('2026-01-01', odoo)],
            },
            'meta': <String, dynamic>{},
          },
        },
      );
      expect(page.says('Agrees: '), isTrue);

      await page.tap('Sales totals');
      expect(find.text('Agrees'), isSaid ? findsOneWidget : findsNothing);
    }
  });

  testWidgets('another account is not acted on before it was read', (tester) async {
    final page = await _open(
      tester,
      (auth) => ComparisonScreen(auth: auth, accountId: 1),
      permissions: const ['admin.view', 'admin.run_sync'],
      answers: {
        '/admin/reconciliation': (Asked asked) => asked.query['connection_id'] == '2'
            ? (403, <String, dynamic>{})
            : {
                'data': {
                  'account': {'id': 1, 'name': 'Primary', 'is_active': true},
                  'accounts': [
                    for (final (id, name) in const [(1, 'Primary'), (2, 'Warehouse')])
                      {'id': id, 'name': name, 'is_active': true, 'companies': <Json>[]},
                  ],
                  'run': {'id': 4, 'state': 'complete', 'source_reads': 1},
                  'measures': <Json>[],
                  'summary': <String, dynamic>{},
                  'rows': <Json>[],
                },
                'meta': <String, dynamic>{},
              },
      },
    );
    expect(page.says('Run a comparison'), isTrue);

    await page.tap('Primary', first: true);
    await page.tap('Warehouse');
    expect(page.says('Run a comparison'), isFalse);
  });

  testWidgets('two findings of one name are told apart by their company before they are opened', (
    tester,
  ) async {
    Json finding(String title, String company) => {
      'check': 'stale_dataset',
      'state': 'confirmed',
      'severity': 'high',
      'title': {'en': title, 'ar': title},
      'dataset': 'orders',
      'company': company,
    };
    final page = await openLegalScreen(
      tester,
      LegalModule.overview,
      permissions: const ['admin.view', 'admin.sync'],
      page: (auth, filters) => DataQualityScreen(auth: auth, filters: filters),
      answers: {
        '/admin/data-quality': {
          'data': {
            'counts': {'confirmed': 3},
            'methodology': {'checks_run': 4, 'conditions_total': 4},
            'confirmed': [
              finding('Example finding that leads', 'First Trading'),
              finding('Example finding', 'First Trading'),
              finding('Example finding', 'Second Trading'),
            ],
          },
          'meta': <String, dynamic>{},
        },
      },
    );
    expect(page.says('Second Trading'), isTrue);
  });

  testWidgets('a recovery without a reason from the server keeps what can be done with it', (
    tester,
  ) async {
    final page = await _open(
      tester,
      (auth) => RecoveryScreen(auth: auth, id: 1),
      answers: {
        '/admin/recoveries/1': {
          'data': {
            'id': 1,
            'state': {'code': 'ready', 'en': 'Ready for its link', 'ar': 'جاهزة لرابطها'},
            'is_open': true,
            'account': {'name': 'Example colleague'},
            'may': {'withdraw': true},
            'steps': <Json>[],
          },
        },
      },
    );
    expect(page.says('Ready for its link'), isTrue);
    expect(page.says('Withdraw the recovery'), isTrue);
  });
}
