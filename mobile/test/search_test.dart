/// The global search box, as the phone reads it and as the phone draws it.
///
/// Five things are worth a test here and nothing else really is: that the answer's shape is
/// read correctly (including `skipped`, which is a list of objects and not of strings), that
/// a term still being typed does not become a request, that a kind the reader may not open
/// is named rather than hidden, that a failed search says it failed instead of showing
/// an empty list — which would read as "there is nothing by that name" — and that a page is found
/// by its name in either language by whoever may open it, and by nobody else.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/records.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/screens/named_pages.dart';
import 'package:premier_dashboard/ui/screens/search_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// The same recorded answer the web screenshot tool uses, read from the repository rather
/// than copied, so both clients are judged against identical figures.
Map<String, dynamic> _fixture(String name) =>
    jsonDecode(File('../tools/screens/fixtures/$name.json').readAsStringSync())
        as Map<String, dynamic>;

Map<String, dynamic> get _searchFixture => _fixture('search');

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

/// Counts what it was asked for, so a test can assert that nothing was asked for at all.
class _CountingClient extends http.BaseClient {
  _CountingClient({this.fail = false, this.permissions});

  final bool fail;

  /// What the reader may do, where a test is about that. Otherwise what the recording says.
  final List<String>? permissions;
  final List<String> searched = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    if (path == '/search') {
      searched.add(request.url.queryParameters['q'] ?? '');
      if (fail) return _json({'message': 'boom'}, 500, request);
      return _json(_searchFixture, 200, request);
    }

    if (path == '/auth/me') {
      final me = _fixture('me');
      if (permissions != null) (me['user'] as Map)['permissions'] = permissions;

      return _json(me, 200, request);
    }

    return _json({'data': <dynamic>[], 'meta': <String, dynamic>{}}, 200, request);
  }

  http.StreamedResponse _json(Map<String, dynamic> body, int status, http.BaseRequest request) =>
      http.StreamedResponse(
        Stream.value(utf8.encode(jsonEncode(body))),
        status,
        headers: {
          'content-type': 'application/json',
          contractHeader.toLowerCase(): '${Env.contract}',
        },
        request: request,
      );
}

void main() {
  group('SearchAnswer', () {
    test('reads the groups, their totals and the kinds that were skipped', () {
      final answer = SearchAnswer.from(_searchFixture);

      expect(answer.groups.map((g) => g.type), ['order', 'invoice', 'customer', 'product']);
      expect(answer.searched, ['order', 'invoice', 'customer', 'product']);

      // Objects, not strings. Reading these as strings would have printed
      // "{type: supplier, reason: not_permitted}" on the owner's screen.
      expect(answer.skipped.map((s) => s.type), ['supplier', 'purchase_order']);
      expect(answer.skipped.first.reason, 'not_permitted');
    });

    test('total is the count in the mirror, not the number of rows returned', () {
      final products = SearchAnswer.from(_searchFixture).groups.last;

      expect(products.total, 7);
      expect(products.hits.length, 3);
      expect(products.isComplete, isFalse);

      final orders = SearchAnswer.from(_searchFixture).groups.first;
      expect(orders.total, 3);
      expect(orders.isComplete, isTrue);
    });

    test('a branch resolves to the customer it belongs to', () {
      final customers = SearchAnswer.from(_searchFixture).groups[2];

      // Both rows carry the commercial partner's id, so opening the branch opens the
      // customer. Two different ids here would be two profiles for one company.
      expect(customers.hits.map((h) => h.id).toSet(), {1004});
    });

    test('no hit carries an amount', () {
      final fixture = _searchFixture;
      final raw = jsonEncode(fixture['data']);

      for (final key in ['amount', 'total_amount', 'currency', 'value', 'revenue', 'balance']) {
        expect(raw.contains('"$key"'), isFalse, reason: 'a search hit must not carry $key');
      }
    });
  });

  group('SearchScreen', () {
    late AuthController auth;
    late FiltersController filters;
    late _CountingClient client;

    Future<void> open(
      WidgetTester tester, {
      String locale = 'en',
      List<NamedPage> pages = const [],
    }) async {
      // Tall enough that the whole answer is built. A ListView does not build what is off
      // screen, and the lines this screen is judged on — "4 more", and the names of the
      // kinds that were skipped — are the last ones on the page.
      tester.view.physicalSize = const Size(900, 2400);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(
        MaterialApp(
          locale: Locale(locale),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: SearchScreen(auth: auth, filters: filters, pages: pages),
        ),
      );
      await tester.pump();
    }

    Future<void> settle(WidgetTester tester) async {
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    Future<void> start({bool fail = false, List<String>? permissions}) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'en',
      });
      client = _CountingClient(fail: fail, permissions: permissions);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    testWidgets('a single character is never sent', (tester) async {
      await start();
      await open(tester);

      await tester.enterText(find.byType(TextField), 'a');
      await settle(tester);

      // The server's floor is two. Asking anyway would earn a 422 and show the reader an
      // error for something they have not finished typing.
      expect(client.searched, isEmpty);
    });

    testWidgets('the term that stops changing is the only one searched', (tester) async {
      await start();
      await open(tester);

      await tester.enterText(find.byType(TextField), 'al');
      await tester.pump(const Duration(milliseconds: 80));
      await tester.enterText(find.byType(TextField), 'al-');
      await tester.pump(const Duration(milliseconds: 80));
      await tester.enterText(find.byType(TextField), 'al-man');
      await settle(tester);

      expect(client.searched, ['al-man']);
    });

    testWidgets('groups are shown with their totals, and the counts are the mirror\'s', (
      tester,
    ) async {
      await start();
      await open(tester);

      await tester.enterText(find.byType(TextField), 'al-man');
      await settle(tester);

      expect(find.text('Orders'), findsOneWidget);
      expect(find.text('SO/2026/0418'), findsOneWidget);
      expect(find.text('Invoices'), findsOneWidget);
      expect(find.text('INV/2026/0591'), findsOneWidget);
      // Seven products matched; three are listed, so the reader is told about the other four
      // rather than left believing there were three.
      expect(find.text('4 more'), findsOneWidget);
    });

    testWidgets('a kind the reader may not open is named, not silently absent', (tester) async {
      await start();
      await open(tester);

      await tester.enterText(find.byType(TextField), 'al-man');
      await settle(tester);

      expect(find.textContaining('Suppliers'), findsOneWidget);
      expect(find.textContaining('Purchase orders'), findsOneWidget);
    });

    testWidgets('a failed search says so instead of showing an empty list', (tester) async {
      await start(fail: true);
      await open(tester);

      await tester.enterText(find.byType(TextField), 'al-man');
      await settle(tester);

      expect(find.textContaining('did not finish'), findsOneWidget);
      expect(find.text('SO/2026/0418'), findsNothing);
    });

    testWidgets('clearing the box clears the answer with it', (tester) async {
      await start();
      await open(tester);

      await tester.enterText(find.byType(TextField), 'al-man');
      await settle(tester);
      expect(find.text('SO/2026/0418'), findsOneWidget);

      await tester.enterText(find.byType(TextField), '');
      await settle(tester);

      // Results left under an empty field invite the reader to open a record they are no
      // longer looking at.
      expect(find.text('SO/2026/0418'), findsNothing);
      expect(find.textContaining('two characters'), findsOneWidget);
    });

    testWidgets('before anything is written, the places that can be gone to stand there', (
      tester,
    ) async {
      final gone = <String>[];
      await start();
      await open(
        tester,
        pages: [
          for (final (name, within) in [('Finance', 'Overview'), ('Exports', 'Records')])
            NamedPage(title: name, within: within, names: const [], open: (_) => gone.add(name)),
        ],
      );

      expect(client.searched, isEmpty);
      expect(find.textContaining('two characters'), findsOneWidget);
      expect(find.text('Overview'), findsOneWidget);
      expect(find.text('Records'), findsOneWidget);
      await tester.tap(find.text('Exports'));
      expect(gone, ['Exports']);

      // What was found takes their room.
      await tester.enterText(find.byType(TextField), 'al-man');
      await settle(tester);
      expect(find.text('Overview'), findsNothing);
      expect(find.text('SO/2026/0418'), findsOneWidget);
    });

    testWidgets('a page is found by either of its names, by whoever may open it', (tester) async {
      const taxSettings = ['finance.view', 'finance.view_tax', 'tax.view_registrations'];
      await start(permissions: taxSettings);
      await open(tester);

      for (final name in ['tax settings', 'اعدادات الضرائب']) {
        await tester.enterText(find.byType(TextField), name);
        await settle(tester);
        expect(find.text('Tax settings'), findsOneWidget, reason: name);
      }

      // The rest of the center is not theirs, so its pages have no names for them.
      await tester.enterText(find.byType(TextField), 'control tower');
      await settle(tester);
      expect(find.text('Control tower'), findsNothing);

      await start(permissions: ['legal.view']);
      await open(tester);
      await tester.enterText(find.byType(TextField), 'tax settings');
      await settle(tester);
      expect(find.text('Tax settings'), findsNothing);
    });

    testWidgets('Arabic names the same kinds in Arabic', (tester) async {
      await start();
      await open(tester, locale: 'ar');

      await tester.enterText(find.byType(TextField), 'al-man');
      await settle(tester);

      expect(find.text('الطلبات'), findsOneWidget);
      expect(find.text('الفواتير'), findsOneWidget);
      expect(find.textContaining('لم يُبحث في'), findsOneWidget);
    });
  });
}
