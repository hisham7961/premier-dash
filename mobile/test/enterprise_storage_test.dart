/// The storages a provider puts the reports of an account in, on the phone.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/ui/screens/enterprise/connect/storage_of_account.dart';
import 'package:premier_dashboard/ui/screens/enterprise/enterprise_page.dart';

import 'enterprise_screen.dart';
import 'legal_screen.dart';

const _host = 'invented-reports.cloud.example';
const _put = 'PUT /enterprise/companies/1/accounts/12/storages/4';

Map<String, dynamic> _storage([Map<String, dynamic> over = const {}]) => {
  'id': 4,
  'host': _host,
  'state': 'asked',
  'says': 'Waits for a yes',
  'says_ar': 'ينتظر الموافقة',
  'seen_at': '2026-12-22T08:00:00Z',
  'decided_at': null,
  'decided_by': null,
  ...over,
};

void main() {
  Future<LegalScreen> open(
    WidgetTester tester,
    List<Map<String, dynamic>> storages, {
    bool mayDecide = true,
    String locale = 'en',
    VoidCallback? decided,
    Map<String, Object> answers = const {},
  }) => openEnterprise(
    tester,
    locale: locale,
    answers: answers,
    page: (auth, filters) => EnterprisePage(
      page: 'enterprise.accounts',
      auth: auth,
      filters: filters,
      regions: (context, subject) => [
        StorageOfAccount(
          desk: subject.desk,
          account: 12,
          life: {
            'storages': storages,
            'may': [if (mayDecide) 'decide_storage'],
          },
          decided: decided,
        ),
      ],
    ),
  );

  testWidgets('the whole name is shown before it is confirmed, and that name is sent', (
    tester,
  ) async {
    var told = 0;
    final screen = await open(
      tester,
      [_storage()],
      decided: () => told++,
      answers: {
        _put: {'data': <String, dynamic>{}},
      },
    );

    expect(screen.says('A reading waits for you'), isTrue);
    expect(screen.says('The provider put a report at $_host.'), isTrue);
    await screen.tap('Confirm this name');
    expect(screen.says('$_host, and from no other name'), isTrue);
    expect(told, 0);
    await screen.send('Confirm this name');
    expect(screen.asked.lastWhere((one) => one.path.endsWith('/accounts/12/storages/4')).body, {
      'approve': true,
      'host': _host,
    });
    expect(told, 1);
  });

  testWidgets('whoever may only look is offered nothing', (tester) async {
    final screen = await open(tester, [_storage()], mayDecide: false);
    expect(screen.lines, contains(_host));
    expect(screen.lines, isNot(contains('Confirm this name')));
    expect(screen.lines, isNot(contains('Refuse')));
  });

  testWidgets('one that holds can be taken back', (tester) async {
    final screen = await open(tester, [
      _storage({'state': 'approved', 'says': 'Approved', 'decided_by': 'Noor'}),
    ]);
    // In sight on its row, and asked once more before it is done.
    expect(screen.lines, contains('Take back'));
    await tester.tap(find.text('Take back'));
    await screen.settle();
    expect(find.text('Take back'), findsAtLeastNWidgets(2));
    expect(screen.says('A reading waits for you'), isFalse);
  });

  testWidgets('nothing stands there where none is named', (tester) async {
    final screen = await open(tester, []);
    expect(screen.lines, isNot(contains('Where the provider puts its reports')));
  });

  testWidgets('Arabic says all of it', (tester) async {
    final screen = await open(tester, [_storage()], locale: 'ar');
    expect(screen.lines, containsAll(['قراءة تنتظر قرارك', 'ينتظر الموافقة']));
    expect(screen.says('enterprise.reports'), isFalse);
  });
}
