/// Reorder, as the phone reads it — V3 §36.
///
/// The screen's whole risk is reassurance it has not earned, so the tests are about the three
/// ways a reorder list misleads: a product whose demand could not be measured quietly reading
/// as well stocked, a lead time somebody typed in reading as one that was measured, and a
/// suggested quantity reading as an order. Nothing here writes to Odoo, and the one button
/// the screen offers records what the owner decided — in Premier, against the exact quantity
/// they were looking at.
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
import 'package:premier_dashboard/models/planning.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart';
import 'package:premier_dashboard/ui/screens/reorder_screen.dart';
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

class _ReorderClient extends http.BaseClient {
  _ReorderClient({this.reorder});

  /// Lets a test hand the screen a list the captured fixture does not contain — an actionable
  /// row, or a reader who may not decide.
  final Map<String, dynamic>? reorder;

  final List<Uri> asked = [];
  final List<Map<String, dynamic>> posted = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');

    if (request.method == 'POST' && path == '/analytics/reorder/decisions') {
      posted.add(jsonDecode((request as http.Request).body) as Map<String, dynamic>);
      return _reply(request, {'data': <String, dynamic>{}});
    }

    if (path == '/analytics/reorder') {
      return _reply(request, reorder ?? _fixture('reorder'));
    }

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      _ => null,
    };

    final body = name == null || !File('../tools/screens/fixtures/$name.json').existsSync()
        ? {'data': <dynamic>[], 'meta': <String, dynamic>{}}
        : _fixture(name);

    return _reply(request, body);
  }

  http.StreamedResponse _reply(http.BaseRequest request, Map<String, dynamic> body) =>
      http.StreamedResponse(
        Stream.value(utf8.encode(jsonEncode(body))),
        200,
        headers: {
          'content-type': 'application/json',
          contractHeader.toLowerCase(): '${Env.contract}',
        },
        request: request,
      );
}

/// The captured list with one row made actionable, so the decision path can be exercised.
Map<String, dynamic> _withActionableRow({bool canDecide = true}) {
  final body = _fixture('reorder');
  final rows = List<Map<String, dynamic>>.from(
    (body['data'] as List).map((raw) => Map<String, dynamic>.from(raw as Map)),
  );

  rows[0] = {
    ...rows[0],
    'risk': 'critical',
    'actionable': true,
    'suggested_quantity': '48.000',
    'estimated_cost': '612.750',
    'cost_currency': 'KWD',
  };

  return {
    'data': rows,
    'meta': {
      ...Map<String, dynamic>.from(body['meta'] as Map),
      'actionable': 1,
      'can_decide': canDecide,
      'by_risk': {
        'out_of_stock': 0,
        'critical': 1,
        'at_risk': 0,
        'adequate': 0,
        'not_assessable': 4,
      },
    },
  };
}

void main() {
  group('the list', () {
    test('counts what it examined and keeps the unjudgeable in view', () {
      final list = ReorderList.from(_fixture('reorder'));

      expect(list.productsAsked, 5);
      expect(list.recommendations, 5);
      expect(list.actionable, 0);
      // Six monthly buckets of projected demand — not six days, which is what the label used
      // to claim.
      expect(list.horizon, 6);
      expect(list.canDecide, isTrue);

      // The figure that must never be dropped: four of the five products could not be judged
      // at all, which is a different statement from being adequately stocked.
      expect(list.notAssessable, 4);
      expect(list.byRisk['adequate'], 1);
      expect(list.byRisk['out_of_stock'], 0);
    });

    test('a judged row keeps its position, cover and unit', () {
      final list = ReorderList.from(_fixture('reorder'));
      final row = list.rows.firstWhere((r) => r.risk == 'adequate');

      expect(row.productId, 17);
      expect(row.companyId, 1);
      expect(row.unit, 'Units');
      expect(row.inventoryPosition, '130.000');
      expect(row.coverDays, 14);
      expect(row.assessable, isTrue);
      // Adequate means nothing to buy, and the engine says so with a nought rather than by
      // leaving the figure out.
      expect(row.suggestedQuantity, '0.000');
      expect(row.decision, isNull);
    });

    test('an unjudgeable row invents neither a cover nor a date', () {
      final list = ReorderList.from(_fixture('reorder'));
      final row = list.rows.firstWhere((r) => r.risk == 'not_assessable');

      expect(row.assessable, isFalse);
      expect(row.actionable, isFalse);
      expect(row.suggestedQuantity, anyOf(isNull, '0.000'));
      expect(row.estimatedCost, isNull);
    });

    test('every row says whether its wait was measured or typed in', () {
      final list = ReorderList.from(_fixture('reorder'));

      for (final row in list.rows) {
        final lead = row.leadTime;
        if (lead == null) continue;

        expect(lead.basisText(false), isNotEmpty, reason: '${row.product} has no English basis');
        expect(lead.basisText(true), isNotEmpty, reason: '${row.product} has no Arabic basis');
        // `configured` is somebody's plan; `measured` is the purchase history's own answer.
        expect(lead.source, isNotNull);
        if (lead.source == 'configured') {
          expect(lead.observations, 0);
        }
      }
    });

    test('carries both standing caveats in both languages', () {
      final list = ReorderList.from(_fixture('reorder'));

      expect(list.positionText(false), contains('less every unit promised'));
      expect(list.positionText(true), isNotEmpty);
      expect(list.budgetsText(false), contains('not applied'));
      expect(list.budgetsText(true), isNotEmpty);
    });
  });

  group('the screen', () {
    late AuthController auth;
    late FiltersController filters;
    late _ReorderClient client;

    Future<void> start({Map<String, dynamic>? reorder}) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _ReorderClient(reorder: reorder);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(
      WidgetTester tester, {
      String locale = 'en',
      Size window = const Size(900, 4800),
    }) async {
      tester.view.physicalSize = window;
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
          home: ReorderScreen(auth: auth, filters: filters),
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('says it is a watch list before it says anything else', (tester) async {
      await start();
      await open(tester);

      expect(find.text('Reorder suggestions'), findsOneWidget);
      // One line under what leads, which no filter can hide; a touch says it in full.
      await tester.tap(find.textContaining('What this list does not do'));
      for (var i = 0; i < 6; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
      expect(find.textContaining('a watch list, not an order'), findsOneWidget);
      expect(find.text('Products examined: 5'), findsOneWidget);
      expect(find.text('Demand projected 6 months ahead'), findsOneWidget);
      expect(find.textContaining('Nothing here writes to Odoo'), findsOneWidget);
    });

    testWidgets('names the products it could not judge rather than dropping them', (tester) async {
      await start();
      await open(tester);

      expect(find.textContaining('4 products could not be assessed at all'), findsOneWidget);
      // And the band carries its count, so the reader sees the shape before tapping.
      expect(find.text('Could not be assessed 4'), findsOneWidget);
    });

    testWidgets('an unmeasurable cover prints as a dash, never a nought', (tester) async {
      await start();
      await open(tester);

      expect(find.text('Days of cover'), findsWidgets);
      // A nought here would read as "out tomorrow", which is a different claim from "nobody
      // could tell". The measured row keeps its real figure beside them.
      expect(find.text('—'), findsWidgets);
      expect(find.text('14'), findsOneWidget);
    });

    testWidgets('what has no shelf prints a dash for what is on hand, and no unit beside it', (
      tester,
    ) async {
      final body = _withActionableRow();
      (body['data'] as List)[0].addAll({'inventory_position': null, 'on_hand': null});
      await start(reorder: body);
      await open(tester);

      expect(find.text('— Units'), findsNothing);
      expect(find.text('130.000 Units'), findsNothing);
      expect(find.text('—'), findsWidgets);
    });

    testWidgets('picking a band asks the server for that band', (tester) async {
      await start();
      await open(tester);

      await tester.tap(find.text('Critical 0'));
      await tester.pumpAndSettle();

      final asked = client.asked.where((u) => u.path.endsWith('/reorder')).toList();
      expect(asked, isNotEmpty);
      expect(asked.last.queryParameters['risk'], 'critical');
    });

    testWidgets(
      'on a phone the bands are one line, and the one that is chosen stands first in it',
      (tester) async {
        await start();
        await open(tester, window: const Size(390, 1600));

        final all = tester.getRect(find.widgetWithText(Choice, 'All'));
        for (final band in ['Out of stock 0', 'Critical 0', 'Could not be assessed 4']) {
          expect(tester.getRect(find.widgetWithText(Choice, band)).top, all.top, reason: band);
        }

        // The last of them lies past the edge, is drawn into sight and pressed.
        await tester.ensureVisible(find.text('Could not be assessed 4'));
        await tester.pumpAndSettle();
        await tester.tap(find.text('Could not be assessed 4'));
        await tester.pumpAndSettle();

        expect(
          client.asked.lastWhere((u) => u.path.endsWith('/reorder')).queryParameters['risk'],
          'not_assessable',
        );
        final chosen = tester.getRect(find.widgetWithText(Choice, 'Could not be assessed 4'));
        expect(chosen.left, lessThan(tester.getRect(find.widgetWithText(Choice, 'All')).left));
        expect(chosen.right, lessThan(390));
      },
    );

    testWidgets('records a decision against the quantity on the screen', (tester) async {
      await start(reorder: _withActionableRow());
      await open(tester);

      expect(find.text('Decide to buy'), findsOneWidget);
      expect(find.text('Mark as ordered'), findsOneWidget);

      await tester.tap(find.text('Decide to buy'));
      await tester.pumpAndSettle();

      expect(client.posted, hasLength(1));
      final body = client.posted.single;
      expect(body['status'], 'approved');
      expect(body['product'], 17);
      expect(body['company'], 1);
      // The decision is filed against the exact figure the owner was reading, not against
      // whatever the next refresh computes.
      expect(body['against_quantity'], '48.000');
    });

    testWidgets('offers no decision to a reader who may not make one', (tester) async {
      await start(reorder: _withActionableRow(canDecide: false));
      await open(tester);

      // The row is still actionable and still shown; only the button is gone, because the
      // server said this reader may look and not decide.
      expect(find.text('Critical 1'), findsOneWidget);
      expect(find.text('Decide to buy'), findsNothing);
      expect(find.text('Mark as ordered'), findsNothing);
      expect(client.posted, isEmpty);
    });

    testWidgets('Arabic names the same things in Arabic', (tester) async {
      await start();
      await open(tester, locale: 'ar');

      expect(find.text('اقتراحات إعادة الطلب'), findsOneWidget);
      // Four is a "few" in Arabic, and the sentence has to agree with it.
      expect(find.textContaining('تعذّر تقييم \u20684\u2069 منتجات'), findsOneWidget);
      await tester.tap(find.textContaining('ما لا تفعله هذه القائمة'));
      for (var i = 0; i < 6; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
      expect(find.textContaining('قائمة متابعة وليست أمر شراء'), findsOneWidget);
    });
  });
}
