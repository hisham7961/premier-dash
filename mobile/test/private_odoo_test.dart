/// An Odoo inside the company's own network, on the phone: how it stands and "Close now". Nothing here opens one.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show ApiClient, contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/data/private_odoo_repository.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/odoo_admin.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/act.dart' show Act;
import 'package:premier_dashboard/ui/screens/private_odoo_card.dart';

const _someone = {'by': 'Example person', 'at': '2026-12-22T08:00:00Z'};

Map<String, dynamic> _answer(String? state, {bool allows = true}) => {
  'data': {
    'server': {'allows': allows},
    'request': state == null
        ? null
        : {
            'id': 7,
            'state': state,
            'host': 'erp.company.example',
            'port': 443,
            'addresses': ['10.20.30.5'],
            'requested': _someone,
            'approved': _someone,
            'opened': _someone,
            'closed': state == 'closed' ? _someone : {'by': null, 'at': null},
          },
    'may': {'close': state != null && state != 'closed'},
  },
};

void main() {
  late List<String> asked;
  late Map<String, dynamic> now;

  Future<void> open(WidgetTester tester, {String locale = 'en', int status = 200}) async {
    asked = [];
    final client = MockClient((request) async {
      final path = request.url.path.replaceFirst('/api/v1', '');
      if (path.contains('/admin/')) asked.add('${request.method} $path');
      if (request.method == 'DELETE') now = _answer('closed');

      return http.Response.bytes(
        utf8.encode(
          jsonEncode(
            status == 200 ? now : {'error': 'refused', 'message': 'Refused by the server.'},
          ),
        ),
        path.contains('/admin/') ? status : 200,
        headers: {'content-type': 'application/json', contractHeader: '${Env.contract}'},
      );
    });
    final api = ApiClient(
      baseUrl: 'https://server.example.test',
      readToken: () async => 'a-token',
      inner: client,
    );
    final account = OdooAccount.listFrom({
      'data': [
        {'id': 3, 'name': 'Example account'},
      ],
    }).single;

    await tester.pumpWidget(
      MaterialApp(
        locale: Locale(locale),
        supportedLocales: const [Locale('en'), Locale('ar')],
        localizationsDelegates: const [
          Strings.delegate,
          GlobalWidgetsLocalizations.delegate,
          ...GlobalMaterialLocalizations.delegates,
        ],
        theme: AppTheme.light(),
        home: Scaffold(
          body: SingleChildScrollView(
            child: PrivateOdooCard(account: account, repository: PrivateOdooRepository(api)),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
  }

  testWidgets('an open way says who opened it and is closed after one question', (tester) async {
    now = _answer('open');
    await open(tester);

    expect(find.text('Open'), findsOneWidget);
    expect(find.textContaining('Opened by'), findsOneWidget);
    expect(find.textContaining('10.20.30.5'), findsOneWidget);

    await tester.tap(find.text('Close now'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Cancel'));
    await tester.pumpAndSettle();
    expect(asked, ['GET /admin/odoo/3/private-destination']);

    await tester.tap(find.text('Close now'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Close it'));
    await tester.pumpAndSettle();
    expect(asked.last, 'DELETE /admin/odoo/3/private-destination');
    expect(find.text('Closed'), findsOneWidget);
    expect(find.textContaining('Closed by'), findsOneWidget);
    expect(find.text('Close now'), findsNothing);
  });

  testWidgets('a server that allows none shows it closed, in Arabic too', (tester) async {
    now = _answer('open', allows: false);
    await open(tester, locale: 'ar');

    expect(find.text('مغلق'), findsOneWidget);
    expect(find.text('مفتوح'), findsNothing);
    expect(find.textContaining('ملف إعداداته'), findsOneWidget);
    expect(find.text('سحب الطلب'), findsOneWidget);
  });

  testWidgets('nothing on record offers nothing to press', (tester) async {
    now = _answer(null);
    await open(tester);

    expect(find.text('Closed'), findsOneWidget);
    expect(find.byType(Act), findsNothing);
  });

  testWidgets('a state that could not be read is not shown as closed', (tester) async {
    now = _answer(null);
    await open(tester, status: 403);

    expect(find.text('Closed'), findsNothing);
    expect(find.text('How this stands could not be read.'), findsOneWidget);
    expect(find.text('Try again'), findsOneWidget);
  });

  test('the phone asks how it stands and ends it, and has no other request about it', () {
    final source = File('lib/data/private_odoo_repository.dart').readAsStringSync();

    for (final verb in ['_api.post(', '_api.put(', '_api.patch(']) {
      expect(source.contains(verb), isFalse, reason: verb);
    }
    expect(RegExp(r'_api\.delete\(').allMatches(source), hasLength(1));
  });
}
