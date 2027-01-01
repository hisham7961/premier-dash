/// Note ٣ on the handset: a row that opens its document, and what the customer buys.
///
/// The owner's complaint was that pressing an order on a customer's screen showed him nothing of
/// the order — "ما بظهرلي محتويات الطلب، أو بفتحها أصلاً" — and that he had no way to see what a
/// customer actually takes. Both halves are claims about what a reader can reach and read, so both
/// are tested that way: by tapping and by reading the words that come back, not by inspecting the
/// widget tree for a handler.
///
/// Four of these are about what must NOT appear:
///
///  - a reader without the destination's own permission gets **no link**, because a link that
///    lands on a refusal reads as a broken app rather than as a permission never granted;
///  - an order with genuinely no lines must not **blame the reader's permissions**, which is the
///    honesty bug cluster C found on the web and whose mirror image was here — the card was drawn
///    only when there were lines, so a withheld list and an empty one both rendered as nothing at
///    all, and both read as a screen that had stopped after the totals;
///  - a product whose value could not be converted shows **the reason**, never a figure and never
///    a zero;
///  - the products are not fetched at all until the card is opened, because the aggregation is the
///    expensive thing on the screen and most readers open a customer to read a phone number.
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
import 'package:premier_dashboard/models/customer_products.dart';
import 'package:premier_dashboard/models/metric.dart';
import 'package:premier_dashboard/models/records.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/customers_screen.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart' show isolated;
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

/// A metric envelope as `Metric::jsonSerialize()` writes it.
Map<String, dynamic> _money(String value, {String currency = 'KWD', int decimals = 3}) => {
  'state': 'ok',
  'value': value,
  'currency': currency,
  'decimals': decimals,
};

Map<String, dynamic> _refused(String reason, {String? detail, Map<String, dynamic>? meta}) => {
  'state': 'unavailable',
  'value': null,
  'reason': reason,
  'detail': detail,
  'detail_ar': detail,
  'meta': ?meta,
};

Map<String, dynamic> _quantity(String value, List<String> units) => {
  'state': 'ok',
  'value': value,
  'meta': {'units': units},
};

/// One row of `GET /customers/{id}/products`, with only the keys a case cares about replaced.
Map<String, dynamic> _product({
  required int id,
  required String name,
  String? sku,
  List<int> companyIds = const [1],
  Object? quantity,
  Object? value,
  String? share,
  String? lastInvoiceDate = '2026-06-18',
}) => {
  'product_id': id,
  'name': name,
  'sku': sku,
  'company_ids': companyIds,
  'quantity': quantity ?? _quantity('8', const ['Units']),
  'value': value ?? _money('140.000'),
  'invoices': 2,
  'lines': 3,
  'first_invoice_date': '2026-06-02',
  'last_invoice_date': lastInvoiceDate,
  'share_percent': share,
};

/// A whole products answer. `products` is passed through exactly as given — including null, which
/// is the server saying the products were not counted rather than that there are none.
Map<String, dynamic> _products(
  List<Map<String, dynamic>> rows, {
  Object? total,
  Object? products = 0,
  int linesWithoutProduct = 0,
  String? unavailableReason,
  int? ceiling,
  String basis = 'all_time',
}) => {
  'data': rows,
  'meta': {
    'currency': 'KWD',
    'currency_decimals': 3,
    'basis': basis,
    'tax_basis': 'excluding_tax',
    'total': total,
    'products': products,
    'shown': rows.length,
    'limit': 100,
    'lines_without_product': linesWithoutProduct,
    'unavailable_reason': unavailableReason,
    'ceiling': ceiling,
  },
};

/// The recorded fixtures, with this test's own answers for the three endpoints under test and the
/// reader's permissions under its control — several of these are about what a narrower role sees.
class _CustomerClient extends http.BaseClient {
  _CustomerClient({this.without = const [], this.order, this.invoice, this.products});

  /// Permissions to take away from the recorded owner before answering `/auth/me`.
  final List<String> without;

  /// Replacements for the recorded order, invoice and products payloads. Null leaves the
  /// fixture — or, for the products, an empty answer.
  final Map<String, dynamic>? order;
  final Map<String, dynamic>? invoice;
  final Map<String, dynamic>? products;

  /// Every path asked for, in order. One test is about a request that must NOT have been made.
  final List<String> asked = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    asked.add(path);

    Map<String, dynamic> body;
    if (path == '/auth/me') {
      body = _fixture('me');
      final user = (body['user'] as Map).cast<String, dynamic>();
      user['permissions'] = [
        for (final permission in (user['permissions'] as List).cast<String>())
          if (!without.contains(permission)) permission,
      ];
      body = {...body, 'user': user};
    } else if (path == '/companies') {
      body = _fixture('companies');
    } else if (path.endsWith('/products')) {
      body = products ?? _products(const []);
    } else if (path.startsWith('/customers/')) {
      body = _fixture('customer');
    } else if (path.startsWith('/orders/')) {
      body = order ?? _fixture('order');
    } else if (path.startsWith('/invoices/')) {
      body = invoice ?? _fixture('invoice');
    } else {
      body = {'data': <dynamic>[], 'meta': <String, dynamic>{}};
    }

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

/// The order fixture with its lines replaced by whatever the case is about.
Map<String, dynamic> _orderWithLines(Object? items, {String? reason}) {
  final data = (_fixture('order')['data'] as Map).cast<String, dynamic>();

  return {
    'data': {...data, 'items': items, 'items_unavailable_reason': ?reason},
  };
}

void main() {
  late _CustomerClient client;

  Future<AuthController> open(
    WidgetTester tester, {
    List<String> without = const [],
    String locale = 'en',
    Map<String, dynamic>? order,
    Map<String, dynamic>? invoice,
    Map<String, dynamic>? products,
    // Tall enough that the whole customer screen is built: it is one `ListView` with its children
    // written out, and the products card is the last of them.
    double height = 4000,
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': locale,
    });

    client = _CustomerClient(without: without, order: order, invoice: invoice, products: products);

    final auth = AuthController(store: _FakeStore(), httpClient: client);
    await auth.bootstrap(biometricRequired: false);

    final filters = FiltersController();
    // The grant, as the shell fills it from the session payload. Two companies, which is what
    // makes note 6's company label earn its place on a row at all.
    filters.setAvailable([
      for (final row in (_fixture('companies')['data'] as List).cast<Map>())
        Company.from(row.cast<String, dynamic>()),
    ]);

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
        home: CustomerDetailScreen(auth: auth, filters: filters, id: '1:1071', title: 'A customer'),
      ),
    );

    for (var i = 0; i < 12; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }

    return auth;
  }

  /// Turns their papers to the orders: the page opens on the invoices, which is what a call is about.
  Future<void> toOrders(WidgetTester tester, [String name = 'Orders']) async {
    await tester.ensureVisible(find.text(name));
    await tester.pump();
    await tester.tap(find.text(name));
    await tester.pump(const Duration(milliseconds: 120));
  }

  /// Turns their papers to the products, which stand further down than the window reaches.
  Future<void> toProducts(WidgetTester tester) async {
    await tester.ensureVisible(find.text('Products'));
    await tester.pump();
    await tester.tap(find.text('Products'));
  }

  Future<void> settle(WidgetTester tester) async {
    for (var i = 0; i < 12; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }
  }

  group('a row opens its document', () {
    testWidgets('tapping an order reaches the order and its lines', (tester) async {
      await open(tester);
      await toOrders(tester);

      // The row, as the customer payload names it.
      expect(find.text('S0200168'), findsOneWidget);

      await tester.tap(find.text('S0200168'));
      await settle(tester);

      // Not the header: the owner's complaint was "مجرد بيانات رقم فاتورة" — a number and nothing
      // of what is in the document. This is a line of the order.
      expect(find.text('Vitalis Omega-3 250ml'), findsOneWidget);
    });

    testWidgets('tapping an invoice reaches the invoice and its lines', (tester) async {
      await open(tester);

      expect(find.text('INV/2026/01750'), findsOneWidget);

      await tester.tap(find.text('INV/2026/01750'));
      await settle(tester);

      expect(find.text('NordMed Electrolyte Mix 250ml'), findsOneWidget);
    });

    testWidgets('a reader without sales.view gets no link to the order', (tester) async {
      await open(tester, without: const ['sales.view']);
      await toOrders(tester);

      // The row is still there and still says what it says; it simply does not lead anywhere.
      expect(find.text('S0200168'), findsOneWidget);

      await tester.tap(find.text('S0200168'));
      await settle(tester);

      // Still on the customer, and nothing of the order on screen. A reader who may not open
      // `/orders/{id}` must not be sent to a refusal by a row that looked tappable.
      expect(find.text('Vitalis Omega-3 250ml'), findsNothing);
      expect(find.text('S0200168'), findsOneWidget);
      expect(
        client.asked.any((path) => path.startsWith('/orders/')),
        isFalse,
        reason: 'the order was fetched for a reader who may not read it',
      );
    });

    testWidgets('a reader without finance.view gets no link to the invoice', (tester) async {
      await open(tester, without: const ['finance.view']);

      await tester.tap(find.text('INV/2026/01750'));
      await settle(tester);

      expect(find.text('NordMed Electrolyte Mix 250ml'), findsNothing);
      expect(client.asked.any((path) => path.startsWith('/invoices/')), isFalse);
    });

    testWidgets('a row that leads nowhere carries no chevron either', (tester) async {
      await open(tester, without: const ['sales.view', 'finance.view']);

      // The affordance and the handler are the same decision. A row that shows the chevron and
      // then does nothing is the broken app this rule exists to avoid, and so is the reverse.
      expect(find.byIcon(Signs.onward), findsNothing);
    });

    testWidgets('and both halves read in Arabic', (tester) async {
      await open(
        tester,
        locale: 'ar',
        order: _orderWithLines(null, reason: 'not_permitted'),
      );
      await toOrders(tester, 'الطلبات');

      await tester.tap(find.text('S0200168'));
      await settle(tester);

      // Arabic is the owner's own language and the product's default, so the sentence he would
      // actually read is the one asserted.
      expect(find.text('تفاصيل بنود الطلب غير مشمولة بصلاحيات دورك.'), findsOneWidget);
    });

    testWidgets('an order with no lines does not blame the reader', (tester) async {
      await open(tester, order: _orderWithLines(const <dynamic>[]));
      await toOrders(tester);

      await tester.tap(find.text('S0200168'));
      await settle(tester);

      expect(find.text('No lines are recorded on this document.'), findsOneWidget);
      expect(
        find.text('Your role does not include order line detail.'),
        findsNothing,
        reason: 'an empty document told the reader their own permissions were at fault',
      );
    });

    testWidgets('an order whose lines are withheld says so, and says which', (tester) async {
      await open(tester, order: _orderWithLines(null, reason: 'not_permitted'));
      await toOrders(tester);

      await tester.tap(find.text('S0200168'));
      await settle(tester);

      expect(find.text('Your role does not include order line detail.'), findsOneWidget);
      expect(find.text('No lines are recorded on this document.'), findsNothing);
    });
  });

  group('the products the customer takes', () {
    testWidgets('are not fetched until the card is opened', (tester) async {
      await open(
        tester,
        products: _products(
          [_product(id: 5771, name: 'NordMed Electrolyte Mix 250ml', share: '61.5000')],
          total: _money('140.000'),
          products: 1,
        ),
      );

      expect(
        client.asked.any((path) => path.endsWith('/products')),
        isFalse,
        reason: 'the aggregation ran for a reader who never opened the card',
      );

      await toProducts(tester);
      await settle(tester);

      expect(client.asked.where((path) => path.endsWith('/products')).length, 1);
      expect(find.text('NordMed Electrolyte Mix 250ml'), findsOneWidget);
    });

    testWidgets('list what was taken, with the share and the total', (tester) async {
      await open(
        tester,
        products: _products(
          [
            _product(id: 1, name: 'Sterile Gauze 10cm', sku: 'SG-10', share: '64.2000'),
            _product(
              id: 2,
              name: 'Nitrile Gloves M',
              value: _money('78.000'),
              quantity: _quantity('12', const ['Box']),
              share: '35.8000',
            ),
          ],
          total: _money('218.000'),
          products: 2,
        ),
      );

      await toProducts(tester);
      await settle(tester);

      expect(find.text('Sterile Gauze 10cm'), findsOneWidget);
      expect(find.text('SG-10'), findsOneWidget);
      expect(find.text('Nitrile Gloves M'), findsOneWidget);

      // The quantity in the unit the server decided it is honestly in, and the share as the
      // server computed it — one place, from four.
      expect(find.textContaining('8 Units'), findsOneWidget);
      expect(find.textContaining('64.2% of spend'), findsOneWidget);
      expect(find.textContaining('12 Box'), findsOneWidget);

      // The total, under the column it totals.
      expect(find.text('Total'), findsOneWidget);
      expect(find.textContaining('218.000'), findsWidgets);

      // Note 6's label, because the grant spans two companies. Isolated, as `CompanyChip` draws
      // every name: a company's name keeps its own direction inside a screen laid out in the
      // other one.
      expect(find.text(isolated('Cedarline Medical Supplies')), findsWidgets);
    });

    testWidgets('a value with no rate on file shows the reason, not a number', (tester) async {
      await open(
        tester,
        products: _products(
          [
            _product(
              id: 3,
              name: 'Imported Dressing Pack',
              value: _refused('missing_exchange_rate'),
              // The share has no answer either where the value has none. Null, never nought.
              share: null,
            ),
          ],
          total: _refused('missing_exchange_rate'),
          products: 1,
        ),
      );

      await toProducts(tester);
      await settle(tester);

      expect(find.text('Imported Dressing Pack'), findsOneWidget);
      // The dictionary sentence, in the reader's own language — not the code, and not a figure.
      expect(find.text('No exchange rate on file for this period'), findsOneWidget);
      expect(find.textContaining('of spend'), findsNothing);
      // Including the total, which is unavailable the moment one product's value is.
      expect(find.text('Not available'), findsWidgets);
    });

    testWidgets('a quantity that mixes units names them rather than adding them', (tester) async {
      await open(
        tester,
        products: _products(
          [
            _product(
              id: 4,
              name: 'Wound Care Assortment',
              quantity: _refused(
                'units_do_not_convert',
                detail: 'Units, kg',
                meta: {
                  'units': ['Units', 'kg'],
                },
              ),
              share: '100.0000',
            ),
          ],
          total: _money('140.000'),
          products: 1,
        ),
      );

      await toProducts(tester);
      await settle(tester);

      expect(find.textContaining('Units that do not convert: Units, kg'), findsOneWidget);
      // The value is still answered: one refused figure does not withhold the other.
      expect(find.textContaining('140.000'), findsWidgets);
    });

    testWidgets('a quantity refused for its kinds says so, not that units do not convert', (
      tester,
    ) async {
      await open(
        tester,
        products: _products(
          [
            _product(
              id: 7,
              name: 'Gauze Roll',
              // The owner's own case: the rows record no kind, and the unit on them is perfectly
              // usable. `units` survives into this refusal because the unit reading ran first,
              // and the panel used to decide its whole sentence from that key alone.
              quantity: _refused(
                'lines_not_classified',
                detail:
                    'None of the 3 invoice lines behind this figure records what kind of line '
                    'Odoo said it was, so a sale cannot be told from the cost of that sale.',
                meta: {
                  'units': ['Units'],
                  'unclassified_rows': 3,
                  'classified_rows': 0,
                },
              ),
              share: '100.0000',
            ),
          ],
          total: _money('140.000'),
          products: 1,
        ),
      );

      await toProducts(tester);
      await settle(tester);

      expect(
        find.textContaining('Units that do not convert'),
        findsNothing,
        reason: 'a product billed in one unit was told its units do not convert',
      );
      expect(find.textContaining('record no kind of line'), findsOneWidget);
    });

    testWidgets('an estimated quantity is badged rather than printed as a fact', (tester) async {
      await open(
        tester,
        products: _products(
          [
            _product(
              id: 8,
              name: 'Surgical Tape',
              // A mirror part-way through the full resynchronisation: one row classified, one
              // not. The figure stands, and it can be twice what was sold.
              quantity: {
                'state': 'estimated',
                'value': '20',
                'basis':
                    '1 of the 2 invoice lines behind this figure record no kind of line, so one '
                    'of them may be the cost of a sale rather than the sale.',
                'basis_ar': 'سطر من سطري الفاتورة خلف هذا الرقم لا يسجّل نوع السطر.',
                'meta': {
                  'units': ['Units'],
                  'unclassified_rows': 1,
                  'classified_rows': 1,
                },
              },
              share: '100.0000',
            ),
          ],
          total: _money('140.000'),
          products: 1,
        ),
      );

      await toProducts(tester);
      await settle(tester);

      expect(find.textContaining('Estimate'), findsOneWidget);
      expect(find.textContaining('may be the cost of a sale'), findsOneWidget);
    });

    testWidgets('a refused aggregation says why, and not that there are none', (tester) async {
      await open(
        tester,
        products: _products(
          const [],
          // Null, not zero: the products were not counted.
          products: null,
          unavailableReason: 'result_too_large',
          ceiling: 5000,
        ),
      );

      await toProducts(tester);
      await settle(tester);

      expect(find.textContaining('more products than can be ranked by value'), findsOneWidget);
      expect(
        find.text('No invoice line for this customer names a product yet.'),
        findsNothing,
        reason: 'a refusal was presented as a customer who buys nothing',
      );
      // And no "the top 0 of 0", which is what a null count read as a zero would produce.
      expect(find.textContaining('in all.'), findsNothing);
    });

    testWidgets('lines with no product are stated rather than dropped', (tester) async {
      await open(
        tester,
        products: _products(
          [_product(id: 5, name: 'Sterile Gauze 10cm', share: '100.0000')],
          total: _money('140.000'),
          products: 1,
          linesWithoutProduct: 4,
        ),
      );

      await toProducts(tester);
      await settle(tester);

      expect(
        find.textContaining('Lines on these invoices that carry no product: 4'),
        findsOneWidget,
      );
    });

    testWidgets('the note says which invoices are being read', (tester) async {
      await open(
        tester,
        products: _products(
          [_product(id: 6, name: 'Sterile Gauze 10cm', share: '100.0000')],
          total: _money('140.000'),
          products: 1,
        ),
      );

      await toProducts(tester);
      await settle(tester);

      // Read off the server's own `meta.basis`, so the sentence and the list cannot disagree.
      expect(find.textContaining('from the beginning'), findsOneWidget);
      expect(find.textContaining('Values are net of tax.'), findsOneWidget);
    });
  });

  group('CustomerProducts', () {
    test('keeps a refused count as null rather than as nought', () {
      final answer = CustomerProducts.from(
        _products(const [], products: null, unavailableReason: 'result_too_large', ceiling: 5000),
      );

      // The whole point. A zero here would make "the products were not counted" read as "this
      // customer buys nothing" on every screen that prints it.
      expect(answer.products, isNull);
      expect(answer.isRefused, isTrue);
      expect(answer.ceiling, 5000);
      // And a null count is not a truncated list: there is no list to have cut.
      expect(answer.isTruncated, isFalse);
    });

    test('a customer with no products at all counts them as nought, with no refusal', () {
      final answer = CustomerProducts.from(_products(const []));

      expect(answer.products, 0);
      expect(answer.isRefused, isFalse);
    });

    test('keeps money as the exact string the server sent', () {
      final answer = CustomerProducts.from(
        _products(
          [
            _product(
              id: 7,
              name: 'Sterile Gauze 10cm',
              value: _money('347991.791'),
              share: '12.3456',
            ),
          ],
          total: _money('347991.791'),
          products: 1,
        ),
      );

      final row = answer.rows.single;

      // Digit for digit. A customer's spend must not pass through a double on its way to a screen.
      expect(row.value.raw, '347991.791');
      expect(row.value.decimals, 3);
      expect(answer.total.raw, '347991.791');
      // The share as sent, to four places, for a client that prints one.
      expect(row.sharePercent, '12.3456');
    });

    test('a refused value is a state with a reason, never a zero', () {
      final answer = CustomerProducts.from(
        _products(
          [
            _product(
              id: 8,
              name: 'Imported Dressing Pack',
              value: _refused('missing_exchange_rate'),
            ),
          ],
          total: _refused('missing_exchange_rate'),
          products: 1,
        ),
      );

      expect(answer.rows.single.value.state, MetricState.unavailable);
      expect(answer.rows.single.value.isAvailable, isFalse);
      expect(answer.rows.single.value.reason, 'missing_exchange_rate');
      expect(answer.rows.single.sharePercent, isNull);
    });

    test('names the units a refused quantity would not add together', () {
      final answer = CustomerProducts.from(
        _products(
          [
            _product(
              id: 9,
              name: 'Wound Care Assortment',
              quantity: _refused(
                'units_do_not_convert',
                meta: {
                  'units': ['Units', 'kg'],
                },
              ),
            ),
          ],
          total: _money('140.000'),
          products: 1,
        ),
      );

      expect(answer.rows.single.quantity.isAvailable, isFalse);
      expect(answer.rows.single.units, ['Units', 'kg']);
    });

    test('reports the basis the server resolved, not the one that was asked for', () {
      expect(CustomerProducts.from(_products(const [], basis: 'period')).basis, 'period');
      // Anything the server does not name as the period is the whole history, which is the
      // default — a client must not invent a third basis out of an unknown word.
      expect(CustomerProducts.from(_products(const [], basis: 'whatever')).basis, 'all_time');
    });

    test('a cut list knows it was cut', () {
      final answer = CustomerProducts.from(
        _products(
          [_product(id: 10, name: 'Sterile Gauze 10cm')],
          total: _money('140.000'),
          products: 340,
        ),
      );

      expect(answer.isTruncated, isTrue);
      expect(answer.shown, 1);
      expect(answer.products, 340);
    });
  });
}
