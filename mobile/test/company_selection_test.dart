/// Which act stores the reader's company selection, on the handset.
///
/// The owner's decision of 2026-12-19: a company selection is stored only by a request that
/// means to store one. `ResolveCompanyContext` used to treat the presence of a `companies`
/// parameter as an explicit choice and write it down, and [FiltersController.query] attaches
/// `companies` to every scoped read once the reader has a selection — so this app's background
/// polling relocated the reader's web tabs mid-session, and a web tab relocated this app: a
/// record list they were reading became a 404 with no act of theirs
/// (`a-read-request-rewrites-the-readers-default-company-scope`, P2, CONFIRMED).
///
/// The server half is pinned in `backend/tests/Feature/Access/ScopeStickinessTest` and the web
/// half in `resources/js/stores/companySelection.test.mjs`. This is the handset's: the one act
/// that is a choice says so, and nothing else does.
library;

import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/data/repositories.dart';
import 'package:premier_dashboard/models/records.dart';
import 'package:premier_dashboard/state/app_state.dart';

void main() {
  /// A controller with the shell's hook installed, and the sets it was handed.
  (FiltersController, List<Set<int>>) wired({Set<int> chosen = const {}}) {
    final sent = <Set<int>>[];
    final filters = FiltersController()
      ..available = const [
        Company(id: 1, name: 'First', displayName: 'First', currency: 'KWD'),
        Company(id: 2, name: 'Second', displayName: 'Second', currency: 'KWD'),
      ]
      ..companyIds = {...chosen}
      ..onCompaniesChosen = sent.add;

    return (filters, sent);
  }

  group('a choice is an act', () {
    test('Apply sends the chosen companies, once', () {
      final (filters, sent) = wired();

      filters.apply(preset: 'last_30_days', companies: {2}, tax: 'excluding', currency: null);

      expect(sent, [
        {2},
      ]);
      expect(filters.companyIds, {2});
    });

    test('Apply that changed no company sends nothing', () {
      final (filters, sent) = wired(chosen: {2});

      // The reader moved the period and left the company alone, which is the common case and
      // the one that used to re-assert the scope on the server.
      filters.apply(preset: 'this_month', companies: {2}, tax: 'excluding', currency: null);

      expect(filters.preset, 'this_month');
      expect(sent, isEmpty, reason: 'a period change asked the server to store the company again');
    });

    test('clearing the selection is a choice and is sent as the empty set', () {
      final (filters, sent) = wired(chosen: {2});

      filters.apply(preset: 'last_30_days', companies: const {}, tax: 'excluding', currency: null);

      expect(sent, [<int>{}]);
      // "Every company I may see" here; on the server the stored choice is cleared rather than
      // left pinning the reader to a company they have just stopped choosing.
      expect(filters.query.containsKey('companies'), isFalse);
    });

    test('the set handed over is a copy, not the controller own', () {
      final (filters, sent) = wired();

      filters.setCompanies({1});
      filters.toggleCompany(2);

      expect(sent, [
        {1},
        {1, 2},
      ], reason: 'a later change rewrote the set an earlier request was given');
    });
  });

  group('and everything else is not', () {
    test('ending the session sends nothing', () {
      final (filters, sent) = wired(chosen: {1, 2});

      filters.reset();

      expect(filters.companyIds, isEmpty);
      expect(sent, isEmpty, reason: 'a sign-out was recorded as the reader choosing every company');
    });

    test('the grant arriving sends nothing', () {
      final (filters, sent) = wired(chosen: {2});

      filters.setAvailable(const [
        Company(id: 2, name: 'Second', displayName: 'Second', currency: 'KWD'),
      ]);
      filters.setCanCombine(true);

      expect(sent, isEmpty);
    });

    test('a controller with no hook installed is a controller, not a crash', () {
      final filters = FiltersController();

      expect(
        () =>
            filters.apply(preset: 'last_30_days', companies: {1}, tax: 'excluding', currency: null),
        returnsNormally,
      );
    });
  });

  test('the switch is one PUT to the selection endpoint, with the ids sorted', () async {
    final seen = <http.Request>[];

    final api = ApiClient(
      baseUrl: 'https://example.test/api/v1',
      readToken: () async => 'token',
      inner: MockClient((request) async {
        seen.add(request);
        return http.Response(
          jsonEncode({
            'data': {
              'companies': [2],
            },
          }),
          200,
          headers: {'content-type': 'application/json', 'x-premier-contract': '${Env.contract}'},
        );
      }),
    );

    await AnalyticsRepository(api).chooseCompanies({7, 2});

    expect(seen, hasLength(1));
    expect(seen.single.method, 'PUT', reason: 'choosing is a write, not a read with a side effect');
    expect(seen.single.url.path, endsWith('/companies/selection'));
    expect(jsonDecode(seen.single.body), {
      'companies': [2, 7],
    });
  });
}
