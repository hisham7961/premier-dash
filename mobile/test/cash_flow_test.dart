/// Cash flow, as the phone reads it and as it draws it — V3 §32.
///
/// The statement is not a forecast of trade and the screen has one job beyond printing it:
/// never letting a reader take it for one. So the tests are about the things that would be
/// read wrongly if they went missing — the lowest balance rather than the closing one, the
/// date it is reached, whether the balance ever goes under at all, whether it only goes under
/// once the owner's own assumptions are applied, and the sentences saying what the statement
/// cannot see.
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
import 'package:premier_dashboard/models/metric.dart';
import 'package:premier_dashboard/models/planning.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/cash_flow_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

Map<String, dynamic> _fixture(String name) =>
    jsonDecode(File('../tools/screens/fixtures/$name.json').readAsStringSync())
        as Map<String, dynamic>;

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

class _CashClient extends http.BaseClient {
  final List<Uri> asked = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/analytics/cash-flow' => 'cash-flow',
      '/analytics/cash-flow/assumptions' => 'cash-flow-assumptions',
      _ => null,
    };

    final body = name == null || !File('../tools/screens/fixtures/$name.json').existsSync()
        ? {'data': <dynamic>[], 'meta': <String, dynamic>{}}
        : _fixture(name);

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
  group('the statement', () {
    test('carries the lowest balance and the date it is reached', () {
      final plan = CashStatement.from(_fixture('cash-flow'));

      // Not the closing balance: a plan that ends well having passed through nothing in week
      // three is not a plan that works, and the minimum is the figure an owner acts on.
      expect(plan.minimumCash.isAvailable, isTrue);
      expect(plan.minimumOn, '2026-12-18');
      expect(plan.openingCash.isAvailable, isTrue);
      expect(plan.closingCash.isAvailable, isTrue);
      expect(plan.currency, 'KWD');
      // The figures stay strings all the way through, at the currency's own precision.
      expect(plan.minimumCash.raw, isA<String>());
      expect(plan.minimumCash.decimals, 3);
    });

    test('says when the balance first goes under, and whether it does at all', () {
      final plan = CashStatement.from(_fixture('cash-flow'));

      expect(plan.hasShortfall, isTrue);
      expect(plan.firstShortfall, '2026-12-18');
      expect(plan.shortfalls, isNotEmpty);
      expect(plan.shortfalls.first.bucket, isNotEmpty);
    });

    test('keeps the owner assumptions on a chain of their own', () {
      final plan = CashStatement.from(_fixture('cash-flow'));

      expect(plan.hasAssumptions, isTrue);
      // A second closing and a second minimum, not a correction of the first: an owner must
      // be able to read the ledger's own answer beside the one their guesses produce.
      expect(plan.closingWithAssumptions, isNotNull);
      expect(plan.minimumWithAssumptions, isNotNull);
      expect(plan.assumptionsApartText(false), isNotEmpty);
      expect(plan.assumptionsApartText(true), isNotEmpty);
    });

    test('carries every warning in both languages', () {
      final plan = CashStatement.from(_fixture('cash-flow'));

      expect(plan.warnings, isNotEmpty);
      expect(plan.warnings.map((w) => w.code), contains('no_sales_are_forecast'));

      for (final warning in plan.warnings) {
        expect(warning.text(false), isNotEmpty, reason: '${warning.code} has no English');
        expect(warning.text(true), isNotEmpty, reason: '${warning.code} has no Arabic');
      }
    });

    test('a bucket keeps its inferred cost out of the measured outflow', () {
      final plan = CashStatement.from(_fixture('cash-flow'));
      final bucket = plan.buckets.first;

      expect(plan.buckets, hasLength(30));
      expect(bucket.opening.isAvailable, isTrue);
      expect(bucket.inflow.isAvailable, isTrue);
      expect(bucket.outflow.isAvailable, isTrue);
      expect(bucket.closing.isAvailable, isTrue);

      // An assumed cost is an estimate the server badges as one, and it is never inside the
      // outflow figure: the two arrive apart and must stay apart.
      final assumed = plan.buckets.map((b) => b.assumedOutflow).whereType<Metric>();
      expect(assumed, isNotEmpty);
      expect(assumed.every((m) => m.isEstimate || !m.isAvailable), isTrue);
    });

    test('names what it counts and what it would count instead', () {
      final plan = CashStatement.from(_fixture('cash-flow'));

      expect(plan.basis, 'expected');
      expect(plan.scenario, 'base');
      expect(plan.bases, containsAll(['confirmed', 'expected']));
      expect(plan.scenarios, containsAll(['optimistic', 'base', 'conservative']));
      expect(plan.horizonPresets, [30, 60, 90]);
      // The sentence that keeps `expected` honest: the amount is real, the timing is not.
      expect(plan.basisMeaning(false), contains('timing is an estimate'));
      expect(plan.basisMeaning(true), isNotEmpty);
    });
  });

  group('the screen', () {
    late AuthController auth;
    late FiltersController filters;
    late _CashClient client;

    Future<void> start() async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _CashClient();
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, {String locale = 'en'}) async {
      tester.view.physicalSize = const Size(900, 4200);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          locale: Locale(locale),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: CashFlowScreen(auth: auth, filters: filters),
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('leads on the lowest balance, not the closing one', (tester) async {
      await start();
      await open(tester);

      expect(find.text('Cash flow plan'), findsOneWidget);
      expect(find.text('Lowest cash balance in the horizon'), findsOneWidget);
      expect(find.textContaining('Reached on'), findsOneWidget);
      // And the fact an owner acts on, in a word rather than only a colour.
      expect(find.textContaining('First below zero on'), findsOneWidget);
    });

    testWidgets('prints what the statement cannot see before the chart', (tester) async {
      await start();
      await open(tester);

      expect(find.textContaining('contains no forecast of sales'), findsOneWidget);
      // And that a closing balance here is not the bank's.
      expect(find.text('Closing with assumptions'), findsOneWidget);
    });

    testWidgets('the horizon the reader picks is the horizon it asks for', (tester) async {
      await start();
      await open(tester);

      await tester.tap(find.text('60 days'));
      await tester.pumpAndSettle();

      final asked = client.asked.where((u) => u.path.endsWith('/cash-flow')).toList();
      expect(asked, isNotEmpty);
      expect(asked.last.queryParameters['horizon'], '60');
    });

    testWidgets('Arabic names the same things in Arabic', (tester) async {
      await start();
      await open(tester, locale: 'ar');

      expect(find.text('خطة التدفق النقدي'), findsOneWidget);
      expect(find.text('أدنى رصيد نقدي خلال المدى'), findsOneWidget);
    });
  });
}
