/// Payments, deliveries and stock on the phone.
///
/// These three lists were built against recorded answers from the real controllers, and the
/// same recordings the web screenshots use. What is worth testing is the handful of places
/// where a wrong reading would put a wrong figure, or a misleading one, in front of the
/// owner: a payment amount silently treated as convertible, a delivery list sorted on one
/// date and labelled with another, stock valuation withheld by permission being printed as
/// zero, and the sentences the server writes about what each list leaves out.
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
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Choice, ChoiceRow;
import 'package:premier_dashboard/ui/screens/logistics_screens.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Read from the repository rather than copied, so the phone and the web are judged against
/// identical figures.
/// The same answer as the whole register: this server has one page of rows, and says so. In a window in which nothing scrolls the
/// next page is asked for by itself, and it would answer that with the same rows once more.
Map<String, dynamic> _whole(String name) {
  final answer = _fixture(name);

  return {
    ...answer,
    'meta': {...answer['meta'] as Map<String, dynamic>, 'last_page': 1},
  };
}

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

/// Records every query string it was asked for, so a test can assert what the screen asked
/// the server rather than only what it drew afterwards.
class _RecordingClient extends http.BaseClient {
  _RecordingClient({this.hideValuation = false});

  /// Serves the balances without `value`, the way the API answers a reader who may see
  /// stock but not what it is worth.
  final bool hideValuation;

  final List<Uri> asked = [];

  List<Map<String, String>> queriesFor(String path) => asked
      .where((uri) => uri.path.replaceFirst('/api/v1', '') == path)
      .map((uri) => uri.queryParameters)
      .toList();

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');

    return switch (path) {
      '/auth/me' => _json(_fixture('me'), request),
      '/payments' => _json(_whole('payments'), request),
      '/deliveries' => _json(_whole('deliveries'), request),
      '/inventory/warehouses' => _json(_fixture('inventory-warehouses'), request),
      '/inventory/balances' => _json(_balances(), request),
      _ => _json({'data': <dynamic>[], 'meta': <String, dynamic>{}}, request),
    };
  }

  Map<String, dynamic> _balances() {
    final body = _whole('inventory-balances');
    if (!hideValuation) return body;

    final rows = (body['data'] as List).cast<Map<String, dynamic>>();
    return {
      'data': [
        for (final row in rows) {...row}..removeWhere((key, _) => key.startsWith('value')),
      ],
      'meta': {
        ...(body['meta'] as Map).cast<String, dynamic>(),
        'valuation_visible': false,
        'valuation_unavailable_reason': 'not_permitted',
      },
    };
  }

  http.StreamedResponse _json(Map<String, dynamic> body, http.BaseRequest request) =>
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

void main() {
  group('a transfer status nobody gave', () {
    /*
     * Odoo 18 removed the field the transfer flag was read from, so against the database
     * this product targets a payment can arrive unclassified. The server publishes that as
     * null. Reading it back as a plain bool on the handset would turn "nobody said" into
     * "not a transfer" on the screen where somebody reads it — the same lie the nullable
     * column was introduced to stop telling, one layer further out.
     */
    test('null is kept as null, not read as no', () {
      final row = PaymentRow.from({
        'id': 1,
        'number': 'UNCLASSIFIED-1',
        'payment_type': 'inbound',
        'state': 'posted',
        'is_internal_transfer': null,
      });

      expect(row.isInternalTransfer, isNull);
    });

    test('a field the server did not send at all is unknown too', () {
      final row = PaymentRow.from({
        'id': 2,
        'number': 'OLD-CLIENT-1',
        'payment_type': 'inbound',
        'state': 'posted',
      });

      expect(row.isInternalTransfer, isNull);
    });

    test('true and false are still read as themselves', () {
      Map<String, dynamic> row(Object? flag) => {
        'id': 3,
        'number': 'X',
        'payment_type': 'inbound',
        'state': 'posted',
        'is_internal_transfer': flag,
      };

      expect(PaymentRow.from(row(true)).isInternalTransfer, isTrue);
      expect(PaymentRow.from(row(false)).isInternalTransfer, isFalse);
    });
  });

  group('the rows', () {
    test('a payment is read with the currency it was paid in and nothing converted', () {
      final rows = (_fixture('payments')['data'] as List).cast<Map<String, dynamic>>();
      final payment = PaymentRow.from(rows.first);

      expect(payment.id, 26741);
      expect(payment.name, 'CUST.IN/2026/00095');
      expect(payment.paymentType, 'inbound');
      expect(payment.isInbound, isTrue);
      expect(payment.partner, 'Orion Medical Centre');
      expect(payment.amount, '6457.878000');
      expect(payment.currency, 'KWD');
      expect(payment.isInternalTransfer, isFalse);
      expect(payment.isReconciled, isTrue);

      // False, and false is an answer. The row below checks the other thing it can be.
      expect(payment.isInternalTransfer, isNotNull);

      // Nothing in this application writes a converted payment amount, so the API does not
      // publish one and the phone has no field to put one in. If this ever fails the server
      // has started sending `amount_company`, and the row should learn to read it rather
      // than the screen inventing a conversion of its own.
      expect(jsonEncode(rows).contains('"amount_company"'), isFalse);
      expect(jsonEncode(rows).contains('"rate_to_company"'), isFalse);
    });

    test('a delivery keeps both of its dates', () {
      final rows = (_fixture('deliveries')['data'] as List).cast<Map<String, dynamic>>();
      final pending = DeliveryRow.from(rows.first);

      expect(pending.name, 'INC02/00163');
      expect(pending.kind, 'incoming');
      expect(pending.state, 'assigned');
      expect(pending.isLate, isTrue);
      expect(pending.daysLate, 1);

      // Scheduled is the only date a pending movement has; completed stays null rather than
      // falling back to the scheduled one, which would read as "delivered".
      expect(pending.scheduledAt, isNotNull);
      expect(pending.completedAt, isNull);

      final done = rows.map(DeliveryRow.from).firstWhere((row) => row.state == 'done');
      expect(done.completedAt, isNotNull);
      expect(done.isLate, isFalse);
    });

    test('a stock row reads the product out of its own object', () {
      final rows = (_fixture('inventory-balances')['data'] as List).cast<Map<String, dynamic>>();
      final row = StockRow.from(rows.first);

      // `product` is a nested object on the wire. Read as a string it would have printed
      // "{id: 5743, name: ...}" on the owner's screen.
      expect(row.product, 'Vitalis Multivitamin 60 Caps');
      expect(row.sku, 'VTL-0105');
      expect(row.warehouse, 'Sharjah Hub');
      expect(row.quantity, '1797.000000');
      expect(row.reserved, '65.000000');
      expect(row.available, '1732.000000');
      expect(row.value, '792713.952420');
      expect(row.valueCurrency, 'AED');
    });

    test('withheld valuation is null, never zero', () {
      final row = StockRow.from({
        'id': 1,
        'product': {'id': 2, 'name': 'Masks', 'sku': 'M-1'},
        'quantity': '10.000000',
      });

      expect(row.value, isNull);
      expect(row.valueCurrency, isNull);
    });

    test('a warehouse option carries the company it belongs to', () {
      final rows = (_fixture('inventory-warehouses')['data'] as List).cast<Map<String, dynamic>>();
      final options = rows.map(WarehouseOption.from).toList();

      expect(options.map((w) => w.name), [
        'Cold Store',
        'Jebel Ali DC',
        'Main Warehouse',
        'Sharjah Hub',
      ]);
      expect(options.first.code, 'WH2');
      // Two companies' warehouses arrive in one list, so the company has to survive the
      // reading or the picker cannot tell two same-named stores apart.
      expect(options.map((w) => w.companyId).toSet(), {1, 2});
    });
  });

  group('the screens', () {
    late AuthController auth;
    late _RecordingClient client;

    Future<void> start({bool hideValuation = false}) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'en',
      });
      client = _RecordingClient(hideValuation: hideValuation);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, Widget screen, {String locale = 'en'}) async {
      // Tall enough that the note above the list and the first rows are all built; a
      // ListView does not build what is off screen.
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
          home: screen,
        ),
      );
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('payments say what they leave out and that the amounts do not add up', (
      tester,
    ) async {
      await start();
      await open(tester, PaymentsScreen(auth: auth));

      // Whom the money moved with leads the row; the number is among the facts on the quiet line under it.
      expect(find.text('Orion Medical Centre'), findsWidgets);
      expect(find.textContaining('CUST.IN/2026/00095'), findsOneWidget);

      // Both sentences come from the server's own `meta`, so the phone and the web cannot
      // describe the same list differently. They are the one line the register opens with: its short names are
      // in sight, a screen reader hears them in full, and a touch says them in full to everybody.
      expect(find.text('What is counted · What the figures are'), findsOneWidget);
      await tester.tap(find.text('What is counted · What the figures are'));
      for (var i = 0; i < 6; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
      expect(find.textContaining("own accounts are excluded"), findsOneWidget);
      expect(find.textContaining('cannot be added together'), findsOneWidget);

      expect(client.queriesFor('/payments').single['include_internal_transfers'], isNull);
    });

    testWidgets('turning internal transfers on asks the server for them', (tester) async {
      await start();
      await open(tester, PaymentsScreen(auth: auth));

      await tester.tap(
        find.ancestor(of: find.byIcon(Signs.swap), matching: find.byType(Choice)).first,
      );
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      final queries = client.queriesFor('/payments');
      expect(queries, hasLength(2));
      expect(queries.last['include_internal_transfers'], '1');
    });

    testWidgets('deliveries are fetched on the date they are labelled with', (tester) async {
      await start();
      await open(tester, DeliveriesScreen(auth: auth));

      // The register asks once; what leads it asks for its counts one row at a time, of the same dates.
      final asked = client.queriesFor('/deliveries');
      expect(asked.map((one) => one['date_basis']).toSet(), {'scheduled'});
      final query = asked.where((one) => one['per_page'] == '25').single;
      // Sent rather than left to the server's default: a list sorted on the scheduled date
      // and labelled with the completed one is how last month's deliveries appear in this
      // month's list.
      expect(query['date_basis'], 'scheduled');
      expect(query['sort'], 'scheduled');
      expect(query['kind'], isNull);

      // The server's sentence about which date the register is built on is the line it opens with.
      await tester.tap(find.text('What is counted'));
      for (var i = 0; i < 6; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
      expect(find.textContaining('scheduled for'), findsOneWidget);
      // Once in the register, and once as the one that has been late the longest.
      expect(find.textContaining('INC02/00163'), findsNWidgets(2));
    });

    testWidgets('choosing a kind sends it, and only kinds the reader may open are offered', (
      tester,
    ) async {
      await start();
      await open(tester, DeliveriesScreen(auth: auth));

      // The kinds are one pick on the register's line and the choices are in its sheet. 'Receipt', not
      // 'incoming': a kind is named the way a reader would say it.
      await tester.tap(find.text('All types'));
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      // The kinds stand over the register as well; the choice is the one in the sheet.
      final receipt = find.descendant(of: find.byType(ChoiceRow), matching: find.text('Receipt'));
      expect(receipt, findsOneWidget);
      await tester.tap(receipt);
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(client.queriesFor('/deliveries').last['kind'], 'incoming');
    });

    testWidgets('Arabic counts the days late in Arabic', (tester) async {
      await start();
      await open(tester, DeliveriesScreen(auth: auth), locale: 'ar');

      // One day late. '1 يوماً' would be the English plural rule wearing Arabic digits.
      expect(find.text('متأخر يوماً واحداً'), findsWidgets);
      await tester.tap(find.text('ما يُحتسب'));
      for (var i = 0; i < 6; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
      expect(find.textContaining('التاريخ المجدول'), findsOneWidget);
    });

    /// The quant list is the stock screen's second view now, not the one it opens on.
    ///
    /// The owner's note of this round asked for the item breakdown — "لازم يكون عارفين هذا
    /// الصنف وين وكم باقي" — and it is the default on both surfaces, so these two tests reach
    /// the by-location list the way a reader does. What each asserts is unchanged.
    Future<void> byLocation(WidgetTester tester) async {
      await tester.tap(find.text('By item'));
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
      await tester.tap(find.text('By location').last);
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('stock is filtered by a warehouse the API offered', (tester) async {
      await start();
      await open(tester, StockScreen(auth: auth));
      await byLocation(tester);

      expect(find.text('Vitalis Multivitamin 60 Caps'), findsOneWidget);

      // Each warehouse is a shelf over the rows, and the shelf is what is pressed.
      await tester.tap(find.text('Jebel Ali DC').first);
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      // 35 is Jebel Ali DC's id in the recorded answer. The picker sends the id, not the
      // name, so two warehouses called the same thing stay two warehouses.
      // What stands over the rows is asked for one row at a time, and is not what this holds.
      final rows = client.queriesFor('/inventory/balances').where((one) => one['per_page'] != '1');
      expect(rows.last['warehouse_id'], '35');
    });

    testWidgets('a shelf and a kind are opened by whoever has the screen read out', (tester) async {
      final heard = tester.ensureSemantics();
      await start();
      await open(tester, StockScreen(auth: auth));
      await byLocation(tester);

      // Both are drawings with one name over them: what is heard as a button answers as one.
      tester.semantics.tap(find.semantics.byLabel(RegExp('^Jebel Ali DC')).first);
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
      final rows = client.queriesFor('/inventory/balances').where((one) => one['per_page'] != '1');
      expect(rows.last['warehouse_id'], '35');

      await open(tester, DeliveriesScreen(auth: auth));
      tester.semantics.tap(find.semantics.byLabel(RegExp('^Receipt: ')).first);
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
      expect(client.queriesFor('/deliveries').last['kind'], 'incoming');
      heard.dispose();
    });

    testWidgets('withheld valuation is said in words, not printed as zero', (tester) async {
      await start(hideValuation: true);
      await open(tester, StockScreen(auth: auth));
      await byLocation(tester);

      expect(find.text('Vitalis Multivitamin 60 Caps'), findsOneWidget);
      expect(find.text('Value not shown'), findsWidgets);
      expect(find.textContaining('0.000'), findsNothing);
    });
  });
}
