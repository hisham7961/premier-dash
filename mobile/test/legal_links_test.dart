/// A link into the Legal & Compliance Center, from a search hit or an alert.
///
/// The one thing that must not go wrong is whose page it opens: a case found by its name and opened
/// on the entity the reader happened to be on would put one company's dispute under another's name.
library;

import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/models/records.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/legal/audit_comparison_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/audit_finding_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_links.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_records.dart';
import 'package:shared_preferences/shared_preferences.dart';

class _FakeStore extends SecureStore {
  @override
  Future<String?> readToken() async => 'fixture-token';

  @override
  Future<void> writeToken(String token) async {}

  @override
  Future<void> clearToken() async {}

  @override
  Future<String?> readDeviceId() async => 'fixture-device';

  @override
  Future<void> writeDeviceId(String id) async {}
}

class _Client extends http.BaseClient {
  _Client(this.permissions);

  final List<String> permissions;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async => http.StreamedResponse(
    Stream.value(
      utf8.encode(
        jsonEncode({
          'data': {
            'id': 1,
            'name': 'Reader',
            'email': 'reader@example.test',
            'permissions': permissions,
            'companies': <dynamic>[],
          },
        }),
      ),
    ),
    200,
    headers: {'content-type': 'application/json', contractHeader.toLowerCase(): '${Env.contract}'},
    request: request,
  );
}

void main() {
  const entities = [
    {'id': 3, 'name': 'Amber', 'kind': 'registered'},
    {'id': 7, 'name': 'Basalt', 'kind': 'registered'},
  ];

  late FiltersController filters;

  Future<VoidCallback? Function(String? link, {LegalModule? otherwise})> reader(
    WidgetTester tester, {
    List<String> permissions = const ['legal.view'],
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': 'en',
    });
    final auth = AuthController(store: _FakeStore(), httpClient: _Client(permissions));
    await auth.bootstrap(biometricRequired: false);
    filters = FiltersController();
    filters.legal.chooseEntity(3);

    late BuildContext here;
    await tester.pumpWidget(
      MaterialApp(
        home: Builder(
          builder: (context) {
            here = context;
            return const SizedBox();
          },
        ),
      ),
    );

    return (link, {otherwise}) =>
        legalLink(here, link, auth: auth, filters: filters, otherwise: otherwise);
  }

  testWidgets('opens on the entity the link names and not on the one being read', (tester) async {
    final link = await reader(tester);

    link('/legal/governance?entity=7&record=5')!();

    expect(filters.legal.entityIn(entities)!['id'], 7);
  });

  testWidgets('opens on the books of the company the link names', (tester) async {
    final link = await reader(tester);
    final answersForTwo = {
      'company_links': [
        for (final id in [1, 9]) {'company_id': id, 'link_state': 'verified'},
      ],
    };
    expect(filters.legal.booksCompanyIn(answersForTwo), isNull);

    link('/legal/audit?company=9')!();

    expect(filters.legal.booksCompanyIn(answersForTwo), 9);
  });

  testWidgets('is no link where the phone has no such page, unless the caller has another', (
    tester,
  ) async {
    final link = await reader(tester);

    expect(link('/legal/nowhere?entity=7'), isNull);
    expect(link('/legal/nowhere?entity=7', otherwise: LegalModule.entities), isNotNull);
    // Nor is anything outside the center, whatever it begins with.
    for (final other in [null, '', '/legalese', '/invoices/7', 'https://example.test/legal']) {
      expect(link(other, otherwise: LegalModule.entities), isNull, reason: '$other');
    }
  });

  testWidgets('is no link for somebody who may not open the page', (tester) async {
    final link = await reader(tester, permissions: const ['sales.view']);

    expect(link('/legal/governance?entity=7'), isNull);
    expect(filters.legal.entityIn(entities)!['id'], 3);
  });

  test('a finding of the audit and a past tax period open on their own pages', () {
    final auth = AuthController(store: _FakeStore(), httpClient: _Client(const []));
    Widget? at(String address) => legalRecord(Uri.parse(address), auth, FiltersController());

    expect(
      at('/legal/audit/findings/9?entity=7'),
      isA<AuditFindingScreen>().having((page) => (page.id, page.books.entityId), 'which', (9, 7)),
    );
    expect(
      at('/legal/audit/periods/12?entity=7'),
      isA<AuditComparisonScreen>().having((page) => (page.run, page.books.entityId), 'which', (
        12,
        7,
      )),
    );
    // The number alone would open on whichever entity was read last.
    expect(at('/legal/audit/periods/12'), isNull);
  });

  test('a search hit carries the address the server gave it', () {
    final hit = SearchHit.from(const {
      'id': 5,
      'title': 'Fixture dispute',
      'to': '/legal/cases?entity=7&record=5',
    });

    expect(hit.link, '/legal/cases?entity=7&record=5');
    expect(SearchHit.from(const {'id': 5, 'title': 'INV/1'}).link, isNull);
  });
}
