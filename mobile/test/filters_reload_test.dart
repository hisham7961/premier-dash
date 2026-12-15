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
import 'package:premier_dashboard/ui/screens/explorer_screen.dart';
import 'package:premier_dashboard/ui/screens/list_screens.dart';
import 'package:premier_dashboard/ui/screens/outlook_screen.dart';
import 'package:premier_dashboard/ui/screens/purchase_orders_screen.dart';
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
          'permissions': <String>[],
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

    testWidgets('the purchase orders start again at page one', (tester) async {
      await open(tester, PurchaseOrdersScreen(auth: auth, filters: filters));
      expect(client.matching('/purchase-orders'), hasLength(1));

      await moveTheWindow(tester);

      final asked = client.matching('/purchase-orders');
      expect(asked, hasLength(2));
      expect(asked.last.queryParameters['range'], 'last_90_days');
      expect(
        asked.last.queryParameters['page'],
        '1',
        reason: 'page two of the old window is not page two of the new one',
      );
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
      await tester.drag(find.byType(ListView), const Offset(0, -4000));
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

      await tester.tap(find.widgetWithText(FilledButton, 'Run'));
      await settle();

      expect(client.explored, hasLength(1));
      expect(client.explored.single['limit'], 20);

      // The reader now changes a control without running it again. The table on screen is
      // still the twenty-row answer.
      await tester.scrollUntilVisible(find.text('50 rows'), 200);
      await tester.tap(find.text('50 rows'));
      await settle();

      await tester.tap(find.widgetWithText(OutlinedButton, 'Save'));
      await settle();

      await tester.enterText(find.byType(TextField).first, 'Monthly revenue');
      await settle();
      await tester.tap(find.widgetWithText(FilledButton, 'Save'));
      await settle();

      expect(client.stored, hasLength(1));
      expect(
        (client.stored.single['definition'] as Map)['limit'],
        20,
        reason: 'saving stores the question that was answered, not the controls as they stand',
      );
    });
  });
}
