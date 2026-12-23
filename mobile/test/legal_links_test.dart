/// A link into the Legal & Compliance Center, from a search hit or an alert.
///
/// The one thing that must not go wrong is whose page it opens: a case found by its name and opened
/// on the entity the reader happened to be on would put one company's dispute under another's name.
library;

import 'dart:convert';
import 'dart:io';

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
import 'package:premier_dashboard/ui/screens/legal/company_life_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/decision_screen.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_links.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_modules.dart';
import 'package:premier_dashboard/ui/screens/legal/legal_records.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'legal_screen.dart';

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
  late AuthController signedIn;

  Future<VoidCallback? Function(String? link, {LegalModule? otherwise})> reader(
    WidgetTester tester, {
    List<String> permissions = const ['legal.view'],
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': 'en',
    });
    final auth = AuthController(store: _FakeStore(), httpClient: _Client(permissions));
    signedIn = auth;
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
    // The link names no entity, and the one being read keeps the books of others.
    expect(
      filters.legal.entityIn([
        ...entities,
        {...answersForTwo, 'id': 8},
      ])!['id'],
      8,
    );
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

  test('every record the server gives an address to has a page of its own here', () {
    final book = File('../backend/app/Domain/Legal/RecordPage.php').readAsStringSync();
    final pages = {
      for (final page in RegExp(r"(\w+)::class => '(/legal/[^']+/)'").allMatches(book))
        page[1]!: page[2]!,
    };
    expect(pages.length, greaterThan(12), reason: 'the server’s addresses could not be read');

    final auth = AuthController(store: _FakeStore(), httpClient: _Client(const []));
    final without = [
      for (final MapEntry(key: record, value: address) in pages.entries)
        if (legalRecord(Uri.parse('${address}41?entity=7'), auth, FiltersController()) == null)
          record,
    ];

    // A company is read on the page that lists them, which opens on the one that is named.
    expect(without, ['LegalEntity']);
    expect(LegalModule.at('/legal/entities/41'), LegalModule.entities);
    for (final address in const [
      '/legal/entities/7/lifecycle',
      '/legal/entities/7/from-file',
      '/legal/entities/7/from-file/duties',
      '/legal/onboarding/7',
      '/legal/onboarding/7/ownership',
      '/legal/documents/41/redacted-copy?entity=7',
    ]) {
      expect(
        legalRecord(Uri.parse(address), auth, FiltersController()),
        isNotNull,
        reason: address,
      );
    }
  });

  testWidgets('a page about tax opens only for whoever holds each of its permissions', (
    tester,
  ) async {
    const registrations = ['/legal/tax-registrations/standing', '/legal/tax-registrations/matters'];
    const amounts = ['/legal/tax-position/reconciliation', '/legal/other-taxes/withholding'];
    const modelled = [
      '/legal/tax-position/alternatives',
      '/legal/tax-ledger/credits',
      '/legal/tax-ledger/provisions',
      '/legal/tax-ledger/results',
    ];
    const workings = ['/legal/tax-position/workings', '/legal/tax-position/workings/5'];
    Future<List<String>> opened(List<String> permissions) async {
      final link = await reader(tester, permissions: permissions);

      return [
        for (final address in [...registrations, ...amounts, ...modelled, ...workings])
          if (legalRecord(Uri.parse(address), signedIn, filters) != null && link(address) != null)
            address,
      ];
    }

    expect(await opened(const ['legal.view']), isEmpty);
    expect(await opened(const ['legal.view', 'tax.view_registrations']), registrations);
    expect(await opened(const ['legal.view', 'legal.view_financial_exposure']), isEmpty);
    expect(await opened(const ['legal.view', 'finance.view_tax', 'tax.view_exposure']), amounts);
    const estimates = ['legal.view', 'legal.view_financial_exposure', 'tax.view_exposure'];
    expect(await opened(estimates), [...amounts, ...modelled]);
    expect(await opened([...estimates, 'finance.view_tax']), [
      ...amounts,
      ...modelled,
      ...workings,
    ]);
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

  // ─── An entity the companies at the top do not show ───

  group('a link about a company that is not chosen at the top', () {
    const harbour = Company(id: 1, name: 'Harbour Trading', displayName: 'Harbour Trading');
    const saltmarsh = Company(id: 2, name: 'Saltmarsh Trading', displayName: 'Saltmarsh Trading');
    Map<String, dynamic> entity(int id, String name, int? company, [String state = 'verified']) => {
      'id': id,
      'name': name,
      'name_ar': null,
      'company_links': [
        if (company != null)
          {
            'id': id,
            'company_id': company,
            'company_name': 'Books of $company',
            'link_state': state,
          },
      ],
    };
    final ofHarbour = entity(11, 'Harbour Trading W.L.L.', 1);
    final ofSaltmarsh = entity(12, 'Saltmarsh Trading W.L.L.', 2);

    /// Follows a link while only the first of the reader's two companies is chosen. The list is what
    /// the server gives: the entities of the companies asked for, or the one asked for by number.
    Future<LegalScreen> follow(
      WidgetTester tester,
      String link, {
      required List<Map<String, dynamic>> known,
      Object? list,
      String locale = 'en',
      Map<String, Object> answers = const {},
    }) async {
      final page = await openLegalScreen(
        tester,
        LegalModule.overview,
        locale: locale,
        permissions: const ['legal.view', 'tax.view_exposure'],
        page: (auth, chosen) {
          filters = chosen..setAvailable(const [harbour, saltmarsh], landing: const [1]);
          auth.api.readCompanies = () => chosen.companyIds;

          return Builder(
            builder: (context) => Scaffold(
              body: TextButton(
                onPressed: legalLink(context, link, auth: auth, filters: chosen),
                child: const Text('Open it'),
              ),
            ),
          );
        },
        answers: {
          '/legal/entities':
              list ??
              (Asked request) {
                final (one, company) = (request.query['entities[]'], request.query['companies[]']);
                final rows = [
                  for (final row in known)
                    if (one == null
                        ? (row['company_links'] as List<dynamic>).any(
                            (link) => '${(link as Map<String, dynamic>)['company_id']}' == company,
                          )
                        : '${row['id']}' == one)
                      row,
                ];

                return rows.isEmpty
                    ? {...legalEntities(), 'data': <dynamic>[]}
                    : legalEntities(rows);
              },
          for (final id in [11, 12]) '/legal/entities/$id/other-taxes': 403,
          ...answers,
        },
      );
      expect(filters.companyIds, {1});
      await page.tap('Open it');

      return page;
    }

    /// Whose taxes were asked for, and for which companies.
    List<(String, String?)> read(LegalScreen page) => [
      for (final one in page.asked)
        if (one.path.endsWith('/other-taxes')) (one.path.split('/')[3], one.query['companies[]']),
    ];
    List<String?> lists(LegalScreen page) => [
      for (final one in page.asked)
        if (one.path == '/legal/entities') one.query['entities[]'],
    ];

    testWidgets('brings that company into view, and asks about no other first', (tester) async {
      final page = await follow(
        tester,
        '/legal/other-taxes?entity=12',
        known: [ofHarbour, ofSaltmarsh],
      );

      expect(filters.companyIds, {2});
      expect(page.says('Now showing Saltmarsh Trading'), isTrue);
      expect(read(page), [('12', '2')]);
      // The list, the entity by its number, and the list with it.
      expect(lists(page), [null, '12', null]);
    });

    testWidgets('moves nothing where the entity is on show', (tester) async {
      final page = await follow(
        tester,
        '/legal/other-taxes?entity=11',
        known: [ofHarbour, ofSaltmarsh],
      );

      expect(filters.companyIds, {1});
      expect(page.says('Now showing'), isFalse);
      expect(read(page), [('11', '1')]);
      expect(lists(page), [null], reason: 'the list is asked for once');
    });

    testWidgets('is not answered for by another company where the reader cannot open it', (
      tester,
    ) async {
      final claimed = entity(12, 'Saltmarsh Trading W.L.L.', 2, 'proposed');

      for (final (link, known) in [
        ('/legal/other-taxes?entity=99', [ofHarbour, ofSaltmarsh]),
        ('/legal/audit?company=7', [ofHarbour, ofSaltmarsh]),
        ('/legal/cases/5?entity=99', [ofHarbour, ofSaltmarsh]),
        ('/legal/other-taxes?entity=12', [ofHarbour, claimed]),
      ]) {
        final page = await follow(tester, link, known: known);

        expect(page.says('This link is about a company you cannot open'), isTrue, reason: link);
        expect(page.says('Harbour Trading W.L.L.'), isFalse, reason: link);
        expect(filters.companyIds, {1}, reason: link);
        expect(page.asked.map((one) => one.path).toSet(), {'/legal/entities'}, reason: link);
      }

      final arabic = await follow(
        tester,
        '/legal/other-taxes?entity=99',
        known: [ofHarbour],
        locale: 'ar',
      );
      expect(arabic.says('هذا الرابط عن شركة لا يمكنك فتحها'), isTrue);
    });

    testWidgets('opens the books of a company on the entity they are of', (tester) async {
      final page = await follow(
        tester,
        '/legal/audit?company=2',
        known: [ofHarbour, ofSaltmarsh],
        answers: const {'/legal/entities/12/books-audit': 403},
      );

      expect(filters.companyIds, {2});
      expect(
        [
          for (final one in page.asked)
            if (one.path.endsWith('/books-audit')) (one.path, one.query['company_id']),
        ],
        [('/legal/entities/12/books-audit', '2')],
      );
    });

    testWidgets('finds an entity recorded since the list was read', (tester) async {
      final planned = entity(13, 'New Holding', null);
      var asked = 0;
      final page = await follow(
        tester,
        '/legal/other-taxes?entity=13',
        known: const [],
        list: (Asked request) {
          asked += 1;

          return legalEntities(asked == 1 ? [ofHarbour] : [ofHarbour, planned]);
        },
        answers: const {'/legal/entities/13/other-taxes': 403},
      );

      expect(filters.companyIds, {1});
      expect(read(page), [('13', '1')]);
    });

    testWidgets('leaves it to the page to say that the list cannot be read', (tester) async {
      final page = await follow(tester, '/legal/other-taxes?entity=12', known: const [], list: 503);

      expect(page.says('you cannot open'), isFalse);
      expect(page.says('Try again'), isTrue);
    });

    testWidgets('gives a decision and a lifecycle the name of their company', (tester) async {
      const gone = 404;
      for (final (link, screen) in [
        ('/legal/governance/5?entity=12', DecisionScreen),
        ('/legal/entities/12/lifecycle', CompanyLifeScreen),
      ]) {
        await follow(
          tester,
          link,
          known: [ofHarbour, ofSaltmarsh],
          answers: const {
            '/legal/entities/12/governance-acts/5': gone,
            '/legal/governance-acts/5': gone,
            '/legal/entities/12/facts': gone,
            '/legal/entities/12/lifecycle': gone,
            '/legal/entities/12/successions': gone,
            '/legal/entities/12/timeline': gone,
          },
        );

        expect(find.byType(screen), findsOneWidget, reason: link);
        expect(filters.companyIds, {2}, reason: link);
      }
    });
  });
}
