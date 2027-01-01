/// What a screen does when the filter sheet closes, and what a list says when a page fails.
///
/// Two defects, both of them about a screen telling the reader one thing while showing them
/// another:
///
/// FLU-01 — three screens read the period, the companies and the currency out of the shared
/// filter controller but never listened to it. The sheet closed on a new period, the chip in
/// the app bar read the new period, and the figures underneath were still the old one's, with
/// nothing on screen to say so.
///
/// FLU-02 — the shared paged list rendered the same spinner for a page still arriving and a
/// page that had failed, for as long as the reader cared to wait, while every further scroll
/// event quietly asked the server for that same page again.
///
/// FLT-004 — the filter sheet collected five choices and then committed them through five
/// independent notifying setters, so one Apply became four waves of requests per mounted tab
/// and three of the four waves named a period, company, tax basis or currency combination the
/// reader had never selected. With no generation guard above it (FLT-002) a superseded wave
/// that finished last painted its figures under the chosen scope's label.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart';
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/models/analysis.dart';
import 'package:premier_dashboard/models/records.dart' as api show Page;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Act, Signs;
import 'package:premier_dashboard/ui/screens/explorer_screen.dart';
import 'package:premier_dashboard/ui/screens/list_screens.dart';
import 'package:premier_dashboard/ui/screens/outlook_screen.dart';
import 'package:premier_dashboard/ui/screens/purchase_orders_screen.dart';
import 'package:premier_dashboard/ui/screens/shell_screen.dart';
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

/// Answers every endpoint with an empty, well-formed body and records what was asked. The
/// figures are beside the point here; which question was asked, and when, is the whole test.
class _Recorder extends http.BaseClient {
  _Recorder({this.permissions = const []});

  final List<String> permissions;
  final List<Uri> asked = [];

  List<Uri> matching(String path) => asked.where((u) => u.path.endsWith(path)).toList();

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');

    final body = switch (path) {
      '/auth/me' => {
        'data': {
          'id': 1,
          'name': 'Owner',
          'email': 'owner@fixtures.test',
          'locale': 'en',
          'permissions': permissions,
          'companies': <dynamic>[],
        },
      },
      '/analytics/forecast' => {'data': <String, dynamic>{}},
      _ => {
        'data': <dynamic>[],
        'meta': {'total': 0, 'current_page': 1, 'last_page': 1},
      },
    };

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      200,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}

/// Answers the Explorer's endpoints from the repository's own fixtures and keeps the bodies
/// it was sent, so a test can assert on the question the screen actually stored.
class _Explorer extends http.BaseClient {
  final List<Map<String, dynamic>> explored = [];
  final List<Map<String, dynamic>> stored = [];

  Map<String, dynamic> _fixture(String name) =>
      jsonDecode(File('../tools/screens/fixtures/$name.json').readAsStringSync())
          as Map<String, dynamic>;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    final sent = request is http.Request && request.body.isNotEmpty
        ? jsonDecode(request.body) as Map<String, dynamic>
        : const <String, dynamic>{};

    final body = switch (path) {
      '/auth/me' => {
        'data': {
          'id': 1,
          'name': 'Owner',
          'email': 'owner@fixtures.test',
          'locale': 'en',
          'permissions': <String>[],
          'companies': <dynamic>[],
        },
      },
      '/analytics/metrics' => _fixture('analytics-metrics'),
      '/analytics/dimensions' => _fixture('analytics-dimensions'),
      '/statistics/explore' => () {
        explored.add((sent['definition'] as Map?)?.cast<String, dynamic>() ?? const {});
        return _fixture('explore');
      }(),
      '/saved-analyses' when request.method == 'POST' => () {
        stored.add(sent);
        return {'data': <String, dynamic>{}};
      }(),
      _ => {
        'data': <dynamic>[],
        'meta': {'total': 0, 'current_page': 1, 'last_page': 1},
      },
    };

    return http.StreamedResponse(
      Stream.value(utf8.encode(jsonEncode(body))),
      200,
      headers: {
        'content-type': 'application/json',
        contractHeader.toLowerCase(): '${Env.contract}',
      },
      request: request,
    );
  }
}

void main() {
  group('the filter signature', () {
    test('changes with the window, the companies, the currency and the tax presentation', () {
      final filters = FiltersController();
      final opening = filters.signature;

      filters.setPreset('this_month');
      expect(filters.signature, isNot(opening), reason: 'a new window is a new question');

      final window = filters.signature;
      filters.setCompanies({4, 2});
      expect(filters.signature, isNot(window));

      final companies = filters.signature;
      filters.setCurrency('AED');
      expect(filters.signature, isNot(companies));

      final currency = filters.signature;
      filters.setTax('including');
      expect(filters.signature, isNot(currency));
    });

    test('does not change when the same filters are set again', () {
      final filters = FiltersController();
      filters.setPreset('this_month');
      filters.setCompanies({2, 4});

      final before = filters.signature;
      filters.setPreset('this_month');
      // A set, written in the other order: the same companies are the same question.
      filters.setCompanies({4, 2});

      expect(filters.signature, before);
    });

    test('carries the dates of a custom range', () {
      final filters = FiltersController();
      filters.setCustom(DateTime(2026, 1, 1), DateTime(2026, 1, 31));
      final january = filters.signature;

      filters.setCustom(DateTime(2026, 2, 1), DateTime(2026, 2, 28));
      expect(filters.signature, isNot(january));
    });
  });

  group('a screen whose filters moved', () {
    late AuthController auth;
    late FiltersController filters;
    late _Recorder client;

    setUp(() async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'en',
      });

      client = _Recorder();
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    });

    Future<void> open(WidgetTester tester, Widget screen) async {
      tester.view.physicalSize = const Size(900, 2400);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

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
          home: screen,
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    Future<void> moveTheWindow(WidgetTester tester) async {
      filters.setPreset('last_90_days');
      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('the outlook asks for the forecast again', (tester) async {
      await open(tester, OutlookScreen(auth: auth, filters: filters));
      expect(client.matching('/analytics/forecast'), hasLength(1));

      await moveTheWindow(tester);

      final asked = client.matching('/analytics/forecast');
      expect(asked, hasLength(2), reason: 'the chip changed; the forecast has to as well');
      expect(asked.last.queryParameters['range'], 'last_90_days');
    });

    testWidgets('the explorer asks which figures the new window offers', (tester) async {
      await open(tester, ExplorerScreen(auth: auth, filters: filters));
      expect(client.matching('/analytics/metrics'), hasLength(1));

      await moveTheWindow(tester);

      final asked = client.matching('/analytics/metrics');
      expect(asked, hasLength(2));
      expect(asked.last.queryParameters['range'], 'last_90_days');
    });

    testWidgets('the orders of the period are narrowed to those that have not come', (
      tester,
    ) async {
      await open(tester, PurchaseOrdersScreen(auth: auth, filters: filters));
      await tester.tap(find.widgetWithText(FilterChip, 'Ordered, not yet received'));
      await tester.pumpAndSettle();

      final asked = client
          .matching('/purchase-orders')
          .where((one) => one.queryParameters.containsKey('range'));
      expect(asked, hasLength(2));
      expect(asked.last.queryParameters['receipt_status'], 'pending');
      expect(asked.last.queryParameters['page'], '1');
    });

    testWidgets('the purchase orders start again at page one', (tester) async {
      await open(tester, PurchaseOrdersScreen(auth: auth, filters: filters));
      // What has not come is of any day and is asked beside the register, by what of it has arrived and never by the days.
      Iterable<Uri> register() => client
          .matching('/purchase-orders')
          .where((one) => !one.queryParameters.containsKey('receipt_status'));
      expect(register(), hasLength(1));
      for (final beside in client.matching('/purchase-orders')) {
        if (register().contains(beside)) continue;
        expect(beside.queryParameters.containsKey('range'), isFalse);
      }

      await moveTheWindow(tester);

      final asked = register();
      expect(asked, hasLength(2));
      expect(asked.last.queryParameters['range'], 'last_90_days');
      expect(
        asked.last.queryParameters['page'],
        '1',
        reason: 'page two of the old window is not page two of the new one',
      );
    });

    testWidgets('the orders of the days are asked with the days', (tester) async {
      await open(tester, OrdersScreen(auth: auth, filters: filters));
      // What waits to be invoiced is of any day and is asked beside the register, never by the days.
      Iterable<Uri> register() => client
          .matching('/orders')
          .where((one) => !one.queryParameters.containsKey('invoice_status'));
      expect(register(), hasLength(1));

      await moveTheWindow(tester);

      expect(register(), hasLength(2));
      expect(register().last.queryParameters['range'], 'last_90_days');
      for (final beside in client.matching('/orders')) {
        if (register().contains(beside)) continue;
        expect(beside.queryParameters['invoice_status'], 'to invoice');
        expect(beside.queryParameters.containsKey('range'), isFalse);
      }
    });

    testWidgets('what waits to be invoiced is of any day, the oldest first', (tester) async {
      await open(tester, OrdersScreen(auth: auth, filters: filters, lens: OrderLens.toInvoice));

      final asked = client.matching('/orders').last.queryParameters;
      expect(asked['invoice_status'], 'to invoice');
      expect(asked['direction'], 'asc');
      expect(asked.containsKey('range'), isFalse);
      expect(find.text('No order waits to be invoiced.'), findsOneWidget);
    });
  });

  group('a paged list whose next page failed', () {
    /// Two pages of nothing much; the second one refuses.
    ({List<int> asked, Future<api.Page<String>> Function(int) fetch}) failing({
      required ApiException onSecondPage,
    }) {
      final asked = <int>[];
      return (
        asked: asked,
        fetch: (page) async {
          asked.add(page);
          if (page > 1) throw onSecondPage;
          return api.Page<String>(
            rows: [for (var i = 0; i < 20; i++) 'row $i'],
            total: 40,
            page: 1,
            lastPage: 2,
          );
        },
      );
    }

    Future<void> open(WidgetTester tester, Widget list) async {
      tester.view.physicalSize = const Size(600, 900);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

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
          home: Scaffold(body: list),
        ),
      );

      for (var i = 0; i < 10; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    Future<void> scrollToTheBottom(WidgetTester tester) async {
      await tester.drag(find.byType(CustomScrollView), const Offset(0, -4000));
      for (var i = 0; i < 10; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('says so, and offers the retry, instead of spinning for ever', (tester) async {
      final source = failing(
        onSecondPage: ApiException(status: 500, code: 'server_error', message: 'boom'),
      );

      await open(
        tester,
        PagedList<String>(
          fetch: source.fetch,
          emptyText: 'nothing',
          itemBuilder: (context, row) => SizedBox(height: 60, child: Text(row)),
        ),
      );
      expect(source.asked, [1]);

      await scrollToTheBottom(tester);

      expect(source.asked, [1, 2], reason: 'the second page was asked for once');
      expect(find.text('Something went wrong'), findsOneWidget);
      expect(find.text('Try again'), findsOneWidget);
      expect(
        find.byType(CircularProgressIndicator),
        findsNothing,
        reason: 'a page that failed is not a page still arriving',
      );
    });

    testWidgets('does not ask again on every further scroll', (tester) async {
      final source = failing(
        onSecondPage: ApiException(status: 0, code: 'offline', message: 'offline'),
      );

      await open(
        tester,
        PagedList<String>(
          fetch: source.fetch,
          emptyText: 'nothing',
          itemBuilder: (context, row) => SizedBox(height: 60, child: Text(row)),
        ),
      );

      await scrollToTheBottom(tester);
      expect(source.asked, [1, 2]);

      // The reader is at the bottom of the list, where the scroll events come from.
      for (var i = 0; i < 4; i++) {
        await scrollToTheBottom(tester);
      }

      expect(source.asked, [
        1,
        2,
      ], reason: 'the same page was asked for once, however much the list is jiggled');
      expect(find.text('No connection'), findsOneWidget);
    });

    testWidgets('asks again when the reader asks it to', (tester) async {
      final source = failing(
        onSecondPage: ApiException(status: 500, code: 'server_error', message: 'boom'),
      );

      await open(
        tester,
        PagedList<String>(
          fetch: source.fetch,
          emptyText: 'nothing',
          itemBuilder: (context, row) => SizedBox(height: 60, child: Text(row)),
        ),
      );
      await scrollToTheBottom(tester);

      await tester.tap(find.text('Try again'));
      for (var i = 0; i < 10; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(source.asked, [1, 2, 2], reason: 'the retry asks for the page that failed');
    });

    testWidgets('offers no retry for a page this account may not read', (tester) async {
      final source = failing(
        onSecondPage: ApiException(status: 403, code: 'forbidden', message: 'no'),
      );

      await open(
        tester,
        PagedList<String>(
          fetch: source.fetch,
          emptyText: 'nothing',
          itemBuilder: (context, row) => SizedBox(height: 60, child: Text(row)),
        ),
      );
      await scrollToTheBottom(tester);

      expect(find.text('Not permitted'), findsOneWidget);
      expect(find.text('Try again'), findsNothing, reason: 'asking again will be refused again');
    });
  });

  group('a saved question', () {
    late AuthController auth;
    late FiltersController filters;
    late _Explorer client;

    setUp(() async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'en',
      });

      client = _Explorer();
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    });

    testWidgets('stores the question that produced the answer on screen', (tester) async {
      tester.view.physicalSize = const Size(900, 2400);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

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
          home: ExplorerScreen(
            auth: auth,
            filters: filters,
            // Opened from a stored question, so the figures are already chosen and the Run
            // button is live without driving the chooser.
            opening: const SavedAnalysis(
              id: 7,
              name: 'Revenue by month',
              description: '',
              kind: 'analysis',
              definition: {
                'metrics': ['revenue'],
                'dimensions': <String>[],
                'grain': 'month',
                'direction': 'desc',
                'limit': 20,
                'visualisation': 'table',
              },
              shared: false,
              mine: true,
            ),
          ),
        ),
      );

      Future<void> settle() async {
        for (var i = 0; i < 12; i++) {
          await tester.pump(const Duration(milliseconds: 120));
        }
      }

      await settle();

      await tester.tap(find.widgetWithText(Act, 'Run'));
      await settle();

      expect(client.explored, hasLength(1));
      expect(client.explored.single['limit'], 20);

      // The reader now changes a control without running it again. The table on screen is
      // still the twenty-row answer.
      await tester.tap(find.byIcon(Signs.tune));
      await settle();
      await tester.ensureVisible(find.text('50 rows'));
      await tester.tap(find.text('50 rows'));
      await settle();
      await tester.tap(find.byTooltip('Close'));
      await settle();

      await tester.tap(find.byTooltip('Save'));
      await settle();

      await tester.enterText(find.byType(TextField).first, 'Monthly revenue');
      await settle();
      await tester.tap(find.widgetWithText(Act, 'Save').last);
      await settle();

      expect(client.stored, hasLength(1));
      expect(
        (client.stored.single['definition'] as Map)['limit'],
        20,
        reason: 'saving stores the question that was answered, not the controls as they stand',
      );
    });
  });

  group('one Apply is one question', () {
    late AuthController auth;
    late FiltersController filters;
    late _Recorder client;

    setUp(() async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'en',
      });

      client = _Recorder(
        permissions: const ['dashboard.view', 'sales.view', 'finance.view', 'inventory.view'],
      );
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    });

    Future<void> openShell(WidgetTester tester) async {
      tester.view.physicalSize = const Size(390, 1600);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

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
          home: ShellScreen(auth: auth, filters: filters, settings: SettingsController()),
        ),
      );

      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    Future<void> settle(WidgetTester tester) async {
      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('a four-field change asks each endpoint once, for what was chosen', (tester) async {
      await openShell(tester);
      final before = client.asked.length;

      // Exactly what the sheet's Apply commits: a new window, a company, a tax presentation
      // and a reporting currency, chosen together and applied together.
      filters.apply(preset: 'this_month', companies: {9}, tax: 'including', currency: 'AED');
      await settle(tester);

      final asked = client.asked.sublist(before);
      final byPath = <String, int>{};
      for (final uri in asked) {
        byPath[uri.path] = (byPath[uri.path] ?? 0) + 1;
      }

      expect(
        byPath.values.where((n) => n > 1),
        isEmpty,
        reason: 'four notifications per Apply asked every endpoint four times over: $byPath',
      );
      expect(asked, isNotEmpty, reason: 'the figures do have to be asked for again');

      // Not one of them names a scope the reader did not choose. Three of the four waves
      // used to: `range=this_month&tax_basis=excluding_tax` went out for a reader who had
      // chosen one company, including-tax and AED.
      var windowed = 0;
      for (final uri in asked) {
        final query = uri.queryParametersAll;
        if (!query.containsKey('range')) continue;
        windowed++;
        expect(query['range'], ['this_month'], reason: '$uri');
        expect(query['companies[]'], ['9'], reason: '$uri');
        expect(query['currency'], ['AED'], reason: '$uri');
        if (query.containsKey('tax_basis')) {
          expect(query['tax_basis'], ['including_tax'], reason: '$uri');
        }
        if (query.containsKey('tax')) expect(query['tax'], ['including'], reason: '$uri');
      }
      expect(windowed, greaterThan(0), reason: 'the figures are asked for with the new window');
    });

    testWidgets('an Apply that changed nothing asks for nothing', (tester) async {
      await openShell(tester);
      final before = client.asked.length;

      filters.apply(
        preset: filters.preset,
        companies: {...filters.companyIds},
        tax: filters.tax,
        currency: filters.currency,
      );
      await settle(tester);

      expect(
        client.asked.sublist(before),
        isEmpty,
        reason: 'closing the sheet on the filters it opened with is not a new question',
      );
    });

    testWidgets('the same change applied twice asks once', (tester) async {
      await openShell(tester);

      filters.apply(preset: 'last_90_days', companies: {}, tax: 'excluding', currency: null);
      await settle(tester);
      final after = client.asked.length;

      filters.apply(preset: 'last_90_days', companies: {}, tax: 'excluding', currency: null);
      await settle(tester);

      expect(client.asked.length, after);
    });

    test('apply notifies once for a whole choice, and not at all for none of it', () {
      final filters = FiltersController();
      var notifications = 0;
      filters.addListener(() => notifications++);

      filters.apply(preset: 'this_month', companies: {4, 2}, tax: 'including', currency: 'AED');
      expect(notifications, 1, reason: 'one reader action is one question');

      filters.apply(preset: 'this_month', companies: {2, 4}, tax: 'including', currency: 'AED');
      expect(notifications, 1, reason: 'the same filters are the same question');

      expect(filters.preset, 'this_month');
      expect(filters.companyIds, {2, 4});
      expect(filters.taxBasis, 'including_tax');
      expect(filters.tax, 'including');
      expect(filters.currency, 'AED');
    });

    test('apply carries a custom range, and drops it when the preset leaves custom', () {
      final filters = FiltersController();

      filters.apply(
        preset: 'custom',
        customStart: DateTime(2026, 1, 1),
        customEnd: DateTime(2026, 1, 31),
        companies: const {},
        tax: 'excluding',
        currency: null,
      );
      expect(filters.preset, 'custom');
      expect(filters.query['start'], '2026-01-01');
      expect(filters.query['end'], '2026-01-31');

      filters.apply(preset: 'this_month', companies: const {}, tax: 'excluding', currency: null);
      expect(filters.customStart, isNull);
      expect(filters.query.containsKey('start'), isFalse);
    });

    test('apply keeps the four-valued tax presentation the sheet never shows', () {
      // The sheet's control has two positions and the model has four. Applying is not the
      // same as choosing excluding-tax.
      final filters = FiltersController()..setTax('breakdown');

      filters.apply(preset: 'this_month', companies: const {}, tax: filters.tax, currency: null);

      expect(filters.tax, 'breakdown');
      expect(filters.analyticsQuery['tax'], 'breakdown');
    });

    test('a selection handed to apply is copied, not aliased', () {
      // `setCompanies` stored the caller's own set, so the sheet's later edits reached the
      // controller without a notification and the signature moved under the listeners' feet.
      final filters = FiltersController();
      final chosen = {1, 2};

      filters.apply(preset: 'this_month', companies: chosen, tax: 'excluding', currency: null);
      chosen.add(3);

      expect(filters.companyIds, {1, 2});
    });
  });
}
