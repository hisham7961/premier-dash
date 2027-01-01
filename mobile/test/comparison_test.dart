/// The comparison of an account with its Odoo: what leads before anybody has compared, and what leads where the two sides
/// disagree. That nobody has asked yet must never read as agreement.
library;

import 'dart:convert';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Digits;
import 'package:premier_dashboard/ui/screens/comparison_screen.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart' show isolated;
import 'package:shared_preferences/shared_preferences.dart';

class _Store extends SecureStore {
  @override
  Future<String?> readToken() async => 'token';

  @override
  Future<String?> readDeviceId() async => 'device';
}

Map<String, dynamic> _row(String period, String status, {String? odoo, String? mirror}) => {
  'measure': 'sales_total',
  'company_id': 1,
  'company_name': 'Medical Supplies',
  'currency': 'KWD',
  'currency_decimals': 3,
  'period_start': period,
  'status': status,
  'odoo_value': odoo,
  'mirror_value': mirror,
  'difference': status == 'differs' ? '-25.500000' : null,
  'note': null,
};

void main() {
  Future<void> open(WidgetTester tester, Map<String, dynamic> data) async {
    tester.view.physicalSize = const Size(760, 3000);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': 'en',
    });
    final auth = AuthController(
      store: _Store(),
      httpClient: MockClient((request) async {
        final answer = request.url.path.endsWith('/admin/reconciliation')
            ? {
                'data': data,
                'meta': {'note': 'Neither side is adjusted.'},
              }
            : {'data': <String, dynamic>{}, 'meta': <String, dynamic>{}};

        return http.Response(
          jsonEncode(answer),
          200,
          headers: {
            'content-type': 'application/json',
            contractHeader.toLowerCase(): '${Env.contract}',
          },
        );
      }),
    );
    await auth.bootstrap(biometricRequired: false);
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        locale: const Locale('en'),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        home: ComparisonScreen(auth: auth),
      ),
    );
    await tester.pumpAndSettle();
  }

  const account = {'id': 1, 'name': 'Cedarline Trading', 'is_active': true};
  const accounts = [
    {
      'id': 1,
      'name': 'Cedarline Trading',
      'is_active': true,
      'companies': [
        {'id': 1, 'name': 'Medical Supplies'},
      ],
    },
  ];

  LeadOfBooks lead(WidgetTester tester) => tester.widget(find.byType(LeadOfBooks));

  testWidgets('that nobody has compared is said in words and drawn as not known', (tester) async {
    await open(tester, {
      'account': account,
      'accounts': accounts,
      'run': null,
      'rows': <dynamic>[],
      'measures': <dynamic>[],
      'summary': <String, dynamic>{},
    });

    expect(find.text('Nothing has been compared yet'), findsOneWidget);
    expect(lead(tester).how, BooksAre.never);
    // This reader may not begin one, and is told so in place of a button.
    expect(find.textContaining('needs the permission'), findsOneWidget);
    expect(find.text('Run a comparison'), findsNothing);
    expect(find.byType(Digits), findsNothing);
  });

  testWidgets('the figure that disagrees stands open with what each side said', (tester) async {
    await open(tester, {
      'account': account,
      'accounts': accounts,
      'run': {'id': 4, 'state': 'complete', 'units_done': 3, 'units_total': 3, 'source_reads': 3},
      'measures': [
        {'key': 'sales_total', 'label': 'Sales totals', 'unit': 'money'},
      ],
      'summary': {'agrees': 1, 'differs': 1, 'source_unavailable': 1},
      'rows': [
        _row('2026-01-01', 'agrees', odoo: '10.000000', mirror: '10.000000'),
        _row('2026-02-01', 'differs', odoo: '125.500000', mirror: '100.000000'),
        _row('2026-03-01', 'source_unavailable'),
      ],
    });

    expect(lead(tester).how, BooksAre.apart);
    expect(find.text('of ${isolated('3')} comparisons'), findsOneWidget);
    expect(find.text('1 period differs, 1 period agrees, 1 period not compared'), findsOneWidget);
    Finder figure(String value) =>
        find.byWidgetPredicate((one) => one is Digits && '${one.value}' == value);
    expect(figure('125.500000'), findsOneWidget);
    expect(figure('100.000000'), findsOneWidget);
    // Where both say the same it is one figure, and has no word.
    expect(figure('10.000000'), findsOneWidget);
    expect(find.text('Agrees'), findsNothing);
    expect(find.text('Odoo did not answer'), findsOneWidget);
  });
}
