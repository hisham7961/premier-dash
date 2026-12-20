/// The source block on the handset's record screen.
///
/// V3 §21–§25 ask every 360° record view to name the company and the connected Odoo account
/// it came out of. The phone's screen is one class serving every record kind, and it showed
/// neither: an order opened as a number, a customer, a date and a total, which is the same
/// screen for the order numbered 42 in each of two connected Odoo databases.
///
/// Two of the five cases here are about what is NOT drawn. An Odoo account's name is itself a
/// fact about the owner's business, so where the server declines to name one — because the
/// reader holds no company in it — the phone must draw nothing at all rather than a blank row,
/// a dash, or the reason code. And where the account and the company read as the same words,
/// one line is right and two is a database row pretending to be a document.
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
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/purchase_orders_screen.dart';
import 'package:premier_dashboard/ui/screens/record_detail_screens.dart';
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

/// `CompanySummaryResource`, as the server sends it inside `source.companies`.
Map<String, dynamic> _company(int id, String name) => {
  'id': id,
  'name': name,
  'odoo_name': name,
  'currency_code': 'KWD',
  'accent_color': null,
  'is_active': true,
};

/// One order, with whatever `source` the case under test is about.
Map<String, dynamic> _order(Map<String, dynamic>? source) => {
  'data': {
    'id': 42,
    'number': 'SO0042',
    'company_id': 1,
    'customer': {'partner_id': 3000, 'name': 'Orion Clinics Group'},
    'date_order': '2026-06-10T09:00:00+03:00',
    'state': 'sale',
    'invoice_status': 'invoiced',
    'delivery_status': 'full',
    'currency': 'KWD',
    'amount_untaxed': '100.000',
    'amount_tax': '0.000',
    'amount_total': '100.000',
    'company_currency': 'KWD',
    'amount_total_company': '100.000',
    'salesperson': 'Layla Nasser',
    'customer_reference': null,
    'is_subscription': false,
    'subscription': null,
    'synced_at': '2026-06-11T06:00:00+00:00',
    'items': <dynamic>[],
    'shipments': {'state': 'ok', 'documents': <dynamic>[]},
    'invoices': {'state': 'ok', 'documents': <dynamic>[]},
    'source': ?source,
  },
};

/// A screenshot fixture with whatever `source` the case under test is about.
///
/// `extra` carries the keys only one endpoint sends — §25's `selling_companies` and its reason —
/// so a product case states them and every other case is unaffected by their absence.
Map<String, dynamic> _withSource(
  String name,
  Map<String, dynamic>? source, {
  Map<String, dynamic>? extra,
}) {
  final body = _fixture(name);
  final data = (body['data'] as Map).cast<String, dynamic>();

  return {
    'data': {...data, 'source': ?source, ...?extra},
  };
}

class _OrderClient extends http.BaseClient {
  _OrderClient(this.source, {this.extra});

  final Map<String, dynamic>? source;

  /// Keys beyond `source` for the one endpoint that sends them; see `_withSource`.
  final Map<String, dynamic>? extra;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    final body = switch (path) {
      '/auth/me' => _fixture('me'),
      '/companies' => _fixture('companies'),
      _ when path.startsWith('/orders/') => _order(source),
      // The transfer and the purchase order serve the same block from
      // `DeliveryController::show()` and `PurchaseOrderController::show()`. Their fixtures are
      // the screenshot runner's, so the case is the real payload with one key added.
      _ when path.startsWith('/deliveries/') => _withSource('delivery', source),
      _ when path.startsWith('/purchase-orders/') => _withSource('purchase-order', source),
      // §25's sellers come from `ProductController::show()` beside the source block, so the
      // product case is the recorded payload with both sets of keys replaced.
      _ when path.startsWith('/products/') => _withSource('product', source, extra: extra),
      _ => {'data': <dynamic>[], 'meta': <String, dynamic>{}},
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
  group('The record screen names where the record came from', () {
    Future<void> open(
      WidgetTester tester, {
      required Map<String, dynamic>? source,
      String locale = 'en',
      Widget Function(AuthController auth)? screen,
      Map<String, dynamic>? extra,
      // The product screen draws a performance section, a chart, a customer list and a warehouse
      // table above the card that carries the source rows, and the list builds lazily: at the
      // 4,000 the other records need, the card is never built and `findsNothing` would be true of
      // anything. Measured — the rows appear from about 9,000 — so the product cases ask for a
      // viewport tall enough to build the whole screen rather than scrolling to a moving target.
      double height = 4000,
    }) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': locale,
      });

      final auth = AuthController(
        store: _FakeStore(),
        httpClient: _OrderClient(source, extra: extra),
      );
      await auth.bootstrap(biometricRequired: false);

      tester.view.physicalSize = Size(900, height);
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
          home: screen?.call(auth) ?? RecordDetailScreen.order(auth: auth, id: 42, title: 'SO0042'),
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('an order names its company and its Odoo account', (tester) async {
      await open(
        tester,
        source: {
          'companies': [_company(1, 'Premier Kuwait')],
          'connection': {'id': 7, 'name': 'Main account'},
          'connection_unavailable_reason': null,
          'connection_matches_company': false,
        },
      );

      expect(find.text('Company'), findsOneWidget);
      expect(find.text('Premier Kuwait'), findsOneWidget);
      expect(find.text('Odoo connection'), findsOneWidget);
      expect(find.text('Main account'), findsOneWidget);
    });

    testWidgets('and says both in Arabic', (tester) async {
      await open(
        tester,
        locale: 'ar',
        source: {
          'companies': [_company(1, 'بريمير الكويت')],
          'connection': {'id': 7, 'name': 'الحساب الرئيسي'},
          'connection_unavailable_reason': null,
          'connection_matches_company': false,
        },
      );

      expect(find.text('الشركة'), findsOneWidget);
      expect(find.text('بريمير الكويت'), findsOneWidget);
      expect(find.text('اتصال أودو'), findsOneWidget);
      expect(find.text('الحساب الرئيسي'), findsOneWidget);
    });

    testWidgets('several companies are named in the plural', (tester) async {
      await open(
        tester,
        source: {
          'companies': [_company(1, 'Premier Kuwait'), _company(2, 'Premier Dubai')],
          'connection': {'id': 7, 'name': 'Main account'},
          'connection_unavailable_reason': null,
          'connection_matches_company': false,
        },
      );

      expect(find.text('Companies'), findsOneWidget);
      expect(find.text('Company'), findsNothing);
      expect(find.text('Premier Kuwait, Premier Dubai'), findsOneWidget);
    });

    /// Arabic separates a list with ، and not with a comma.
    ///
    /// The join picks its separator from the locale, and until this case existed the Arabic
    /// branch of that ternary was never run: the plural case was English and the Arabic case
    /// had one company. A list drawn with a Latin comma in an Arabic sentence is the small
    /// tell that a screen was translated rather than written, and here it would have shipped
    /// behind a passing suite.
    testWidgets('several companies are separated the Arabic way', (tester) async {
      await open(
        tester,
        locale: 'ar',
        source: {
          'companies': [_company(1, 'بريمير الكويت'), _company(2, 'بريمير دبي')],
          'connection': {'id': 7, 'name': 'الحساب الرئيسي'},
          'connection_unavailable_reason': null,
          'connection_matches_company': false,
        },
      );

      expect(find.text('الشركات'), findsOneWidget);
      expect(find.text('بريمير الكويت، بريمير دبي'), findsOneWidget);
      expect(find.text('بريمير الكويت, بريمير دبي'), findsNothing);
    });

    /// One account, one company, one name: a document does not state its own filing twice.
    testWidgets('a company named after its account is not said twice', (tester) async {
      await open(
        tester,
        source: {
          'companies': [_company(1, 'Premier Group')],
          'connection': {'id': 7, 'name': 'Premier Group'},
          'connection_unavailable_reason': null,
          'connection_matches_company': true,
        },
      );

      expect(find.text('Company'), findsOneWidget);
      expect(find.text('Premier Group'), findsOneWidget);
      expect(find.text('Odoo connection'), findsNothing);
    });

    /// The disclosure case: the reader holds nothing in the account the row was stamped with,
    /// so the server sent no name. Nothing is drawn — not a row, not a dash, not the code.
    testWidgets('an account the server would not name is not drawn at all', (tester) async {
      await open(
        tester,
        source: {
          'companies': [_company(1, 'Premier Kuwait')],
          'connection': null,
          'connection_unavailable_reason': 'not_permitted',
          'connection_matches_company': false,
        },
      );

      expect(find.text('Company'), findsOneWidget);
      expect(find.text('Premier Kuwait'), findsOneWidget);
      expect(find.text('Odoo connection'), findsNothing);
      expect(find.textContaining('not_permitted'), findsNothing);
    });

    /// A product Odoo shares across a whole account carries no company, and the account then
    /// carries the whole of the answer.
    testWidgets('no company means the account alone', (tester) async {
      await open(
        tester,
        source: {
          'companies': <dynamic>[],
          'connection': {'id': 7, 'name': 'Main account'},
          'connection_unavailable_reason': null,
          'connection_matches_company': false,
        },
      );

      expect(find.text('Company'), findsNothing);
      expect(find.text('Companies'), findsNothing);
      expect(find.text('Odoo connection'), findsOneWidget);
      expect(find.text('Main account'), findsOneWidget);
    });

    /// An endpoint that has not been given the block yet is not a crash and not a blank row.
    testWidgets('a payload with no source block draws no source rows', (tester) async {
      await open(tester, source: null);

      expect(find.text('SO0042'), findsWidgets);
      expect(find.text('Company'), findsNothing);
      expect(find.text('Odoo connection'), findsNothing);
    });

    // The two record kinds that carried no source block until `DeliveryController::show()` and
    // `PurchaseOrderController::show()` were given one. Both read the same `source` through the
    // same `recordSourceRows`, so what is being checked here is the wiring, not the rule.
    testWidgets('a transfer names its company and its Odoo account', (tester) async {
      await open(
        tester,
        source: {
          'companies': [_company(1, 'Premier Kuwait')],
          'connection': {'id': 7, 'name': 'Kuwait Odoo'},
          'connection_unavailable_reason': null,
          'connection_matches_company': false,
        },
        screen: (auth) => RecordDetailScreen.delivery(auth: auth, id: 42, title: 'WH/OUT/0001'),
      );

      expect(find.text('Company'), findsOneWidget);
      expect(find.text('Premier Kuwait'), findsOneWidget);
      expect(find.text('Odoo connection'), findsOneWidget);
      expect(find.text('Kuwait Odoo'), findsOneWidget);
    });

    testWidgets('a purchase order names its company and its Odoo account', (tester) async {
      await open(
        tester,
        source: {
          'companies': [_company(1, 'Premier Kuwait')],
          'connection': {'id': 7, 'name': 'Kuwait Odoo'},
          'connection_unavailable_reason': null,
          'connection_matches_company': false,
        },
        screen: (auth) => PurchaseOrderDetailScreen(auth: auth, id: 42, title: 'PO0042'),
      );

      expect(find.text('Company'), findsOneWidget);
      expect(find.text('Premier Kuwait'), findsOneWidget);
      expect(find.text('Odoo connection'), findsOneWidget);
      expect(find.text('Kuwait Odoo'), findsOneWidget);
    });

    /*
     * §25, on the handset.
     *
     * A product Odoo shares across a whole account is pinned to no company, so the two rows
     * above draw nothing for it and the screen said nothing at all about where it belongs while
     * the web page named the companies selling it. The three cases below are the three states
     * the server answers with, and they are deliberately three and not two: a product nobody has
     * sold and a reader who may not be told who sold it must not read the same, because that is
     * how a withheld figure gets reported as a zero.
     */
    testWidgets('a shared product names the companies that sell it', (tester) async {
      await open(
        tester,
        source: {
          'companies': <dynamic>[],
          'connection': {'id': 7, 'name': 'Kuwait Odoo'},
          'connection_unavailable_reason': null,
          'connection_matches_company': false,
        },
        extra: {
          'selling_companies': [_company(1, 'Premier Kuwait'), _company(2, 'Premier Gulf')],
          'selling_companies_unavailable_reason': null,
        },
        screen: (auth) => RecordDetailScreen.product(auth: auth, id: 42, title: 'Panadol 500mg'),
        height: 12000,
      );

      // No company row: Odoo pinned the product to none, and the screen does not invent one.
      expect(find.text('Company'), findsNothing);
      expect(find.text('Companies'), findsNothing);
      expect(find.text('Sold by'), findsOneWidget);
      expect(find.text('Premier Kuwait, Premier Gulf'), findsOneWidget);
    });

    testWidgets('a product nobody has sold says so rather than drawing nothing', (tester) async {
      await open(
        tester,
        source: {
          'companies': <dynamic>[],
          'connection': {'id': 7, 'name': 'Kuwait Odoo'},
          'connection_unavailable_reason': null,
          'connection_matches_company': false,
        },
        extra: {'selling_companies': <dynamic>[], 'selling_companies_unavailable_reason': null},
        screen: (auth) => RecordDetailScreen.product(auth: auth, id: 42, title: 'Panadol 500mg'),
        height: 12000,
      );

      expect(find.text('Sold by'), findsOneWidget);
      expect(find.text('Not sold by any company yet'), findsOneWidget);
    });

    testWidgets('a reader without sales is told the sellers are withheld', (tester) async {
      await open(
        tester,
        source: {
          'companies': <dynamic>[],
          'connection': {'id': 7, 'name': 'Kuwait Odoo'},
          'connection_unavailable_reason': null,
          'connection_matches_company': false,
        },
        extra: {
          'selling_companies': <dynamic>[],
          'selling_companies_unavailable_reason': 'not_permitted',
        },
        screen: (auth) => RecordDetailScreen.product(auth: auth, id: 42, title: 'Panadol 500mg'),
        height: 12000,
      );

      expect(find.text('Sold by'), findsOneWidget);
      expect(find.text('Needs the sales permission'), findsOneWidget);
      expect(find.text('Not sold by any company yet'), findsNothing);
    });

    testWidgets('and names them in Arabic, separated the Arabic way', (tester) async {
      await open(
        tester,
        locale: 'ar',
        source: {
          'companies': <dynamic>[],
          'connection': {'id': 7, 'name': 'Kuwait Odoo'},
          'connection_unavailable_reason': null,
          'connection_matches_company': false,
        },
        extra: {
          'selling_companies': [_company(1, 'Premier Kuwait'), _company(2, 'Premier Gulf')],
          'selling_companies_unavailable_reason': null,
        },
        screen: (auth) => RecordDetailScreen.product(auth: auth, id: 42, title: 'Panadol 500mg'),
        height: 12000,
      );

      expect(find.text('\u062A\u0628\u064A\u0639\u0647'), findsOneWidget);
      expect(find.text('Premier Kuwait\u060C Premier Gulf'), findsOneWidget);
    });

    testWidgets('an order carries no sellers row at all', (tester) async {
      await open(
        tester,
        source: {
          'companies': [_company(1, 'Premier Kuwait')],
          'connection': {'id': 7, 'name': 'Kuwait Odoo'},
          'connection_unavailable_reason': null,
          'connection_matches_company': false,
        },
      );

      // The row is keyed off the payload, and only the product endpoint sends those keys.
      expect(find.text('Sold by'), findsNothing);
      expect(find.text('Not sold by any company yet'), findsNothing);
    });
  });
}
