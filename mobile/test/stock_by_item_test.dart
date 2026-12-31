/// The stock breakdown on the handset — owner's note 2.
///
/// Four complaints, and what is worth testing about each is the place a wrong reading would
/// put a wrong or a misleading figure in front of the owner:
///
///  1. **"المخزون مو مبين بأي شركة"** — the row names its company, and names it from the
///     reader's grant rather than from the figure's own payload.
///  2. **"الكمية المتوفرة شو هي؟"** — the three quantities are each labelled, the disclosure
///     resolves the registry ids the server names in `meta.figures`, and the label that
///     produced the question is corrected.
///  3. **"المخازن والمجموع من الصنف"** — the places add up to the total, exactly, and the
///     screen prints the server's figures rather than any of its own.
///  4. **"وين وكم باقي"** — a warehouse holding none of an item is absent and is never drawn
///     as a zero; stock whose warehouse the mirror could not name is shown and explained.
///
/// The payloads here are written out rather than read from `tools/screens/fixtures`, because
/// there is no recording of `/inventory/by-item` yet and the invariants under test are about
/// exact decimal strings — a fixture would have to be hand-written to carry them anyway. Each
/// one is the shape `StockByItemQuery` produces, which is what
/// `backend/tests/Feature/Inventory/StockByItemTest.php` asserts on the other side.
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
import 'package:premier_dashboard/core/money.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/metric_registry.dart';
import 'package:premier_dashboard/models/records.dart' show Company;
import 'package:premier_dashboard/models/stock_items.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show EntryRow, Shape;
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/logistics_screens.dart';
import 'package:premier_dashboard/ui/widgets/inventory/places.dart';
import 'package:premier_dashboard/ui/widgets/inventory/stock_item_row.dart';
import 'package:shared_preferences/shared_preferences.dart';

// ------------------------------------------------------------------ payloads

/// One place: a warehouse with its shelves, or — with `warehouse` null — the stock whose
/// warehouse the mirror could not resolve.
Map<String, dynamic> _place({
  int? id,
  String? name,
  String? code,
  required String onHand,
  String reserved = '0',
  String? freeToUse,
  int lots = 0,
  String? countedAt,
  List<Map<String, dynamic>> locations = const [],
}) => {
  'warehouse': id == null ? null : {'id': id, 'name': name, 'code': code},
  'on_hand': onHand,
  'reserved': reserved,
  'free_to_use': freeToUse ?? onHand,
  'lot_count': lots,
  'counted_at': countedAt,
  'locations': locations,
};

Map<String, dynamic> _location(String name, String onHand) => {
  'id': name.hashCode,
  'name': name,
  'on_hand': onHand,
  'reserved': '0',
  'free_to_use': onHand,
  'lot_count': 0,
};

/// An item as the endpoint sends it: one company, one product, a total and its places.
Map<String, dynamic> _item({
  int companyId = 1,
  int productId = 5743,
  String name = 'Vitalis Multivitamin 60 Caps',
  String sku = 'VTL-0105',
  String? unit = 'Units',
  required String onHand,
  String reserved = '0',
  String? freeToUse,
  required List<Map<String, dynamic>> places,
  Map<String, dynamic>? value,
  bool withValue = true,
}) => {
  'company_id': companyId,
  'product': {'id': productId, 'name': name, 'sku': sku},
  'unit': unit,
  'total': {'on_hand': onHand, 'reserved': reserved, 'free_to_use': freeToUse ?? onHand},
  'storage_records': places.fold<int>(0, (sum, place) {
    final locations = place['locations'] as List;
    return sum + (locations.isEmpty ? 1 : locations.length);
  }),
  'has_unplaced_stock': places.any((place) => place['warehouse'] == null),
  'counted_at': '2026-12-18T09:00:00+03:00',
  'places': places,
  if (withValue)
    'value':
        value ??
        {
          'amount': '792713.952420',
          'currency': 'AED',
          'currency_decimals': 2,
          'rows_without_value': 0,
          'unavailable_reason': null,
        },
};

/// The `meta` block the endpoint publishes, including the two things the screen may not guess:
/// which registry figures its quantities are, and how many warehouses the reader has.
Map<String, dynamic> _meta({int warehousesInScope = 7, int total = 1}) => {
  'total': total,
  'current_page': 1,
  'last_page': 1,
  'per_page': 25,
  'company_scope': [1, 2],
  'warehouse_id': null,
  'warehouses_in_scope': warehousesInScope,
  'figures': {
    'on_hand': 'stock_quantity',
    'reserved': 'reserved_quantity',
    'free_to_use': 'available_quantity',
  },
  'valuation_visible': true,
  'valuation_unavailable_reason': null,
  'scope_note':
      'Internal storage locations only. A warehouse this item is not listed under '
      'holds no stock position in the mirror, which is not the same as holding none.',
  'scope_note_ar':
      'مواقع التخزين الداخلية فقط. والمستودع الذي لا يظهر تحت الصنف ليس له رصيد '
      'مسجَّل في النسخة المحلية، وهذا غير القول بأن رصيده صفر.',
};

/// The three registry entries the breakdown's disclosure resolves, in the shape
/// `GET /analytics/metrics` sends them.
const _registry = {
  'data': [
    {
      'id': 'stock_quantity',
      'label': 'Stock on hand',
      'label_ar': 'المخزون المتاح',
      'description': 'Quantity held in internal stock locations as the last sync recorded it.',
      'description_ar': 'الكمية الموجودة في مواقع التخزين الداخلية كما سجَّلتها آخر مزامنة.',
      'source_description': 'Stock held in internal locations.',
      'source_description_ar': 'المخزون الموجود في المواقع الداخلية.',
      'date_basis': 'as_of_last_sync',
      'permission': 'inventory.view',
    },
    {
      'id': 'reserved_quantity',
      'label': 'Reserved',
      'label_ar': 'المحجوز',
      'description': 'Stock reserved against orders, as the last sync recorded it.',
      'description_ar': 'المخزون المحجوز مقابل الطلبات، كما سجَّلته آخر مزامنة.',
      'source_description': 'Stock held in internal locations.',
      'source_description_ar': 'المخزون الموجود في المواقع الداخلية.',
    },
    {
      'id': 'available_quantity',
      'label': 'Available to sell',
      'label_ar': 'المتاح للبيع',
      'description': 'Stock on hand less what is reserved against orders.',
      'description_ar': 'المخزون المتاح ناقص المحجوز مقابل الطلبات.',
      'source_description': 'Stock held in internal locations.',
      'source_description_ar': 'المخزون الموجود في المواقع الداخلية.',
    },
  ],
  'meta': <String, dynamic>{},
};

// ------------------------------------------------------------------ fixtures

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

/// Serves one page of `/inventory/by-item` and records what was asked for it.
class _Client extends http.BaseClient {
  _Client({required this.body});

  Map<String, dynamic> body;
  final List<Uri> asked = [];

  List<Map<String, String>> queriesFor(String path) => asked
      .where((uri) => uri.path.replaceFirst('/api/v1', '') == path)
      .map((uri) => uri.queryParameters)
      .toList();

  /// The questions for the rows of a list. What stands over them is asked for one row at a time.
  List<Map<String, String>> rowsAsked(String path) => [
    for (final one in queriesFor(path))
      if (one['per_page'] != '1') one,
  ];

  /// Whether what stands over the rows is refused, and which warehouses there are.
  bool breaksAtTheHead = false;
  List<Map<String, Object>> warehouses = const [
    {'id': 11, 'name': 'Main Warehouse', 'code': 'WH1', 'company_id': 1},
    {'id': 35, 'name': 'Jebel Ali DC', 'code': 'WH2', 'company_id': 2},
  ];

  static const _me = {
    'user': {
      'id': 1,
      'name': 'Owner',
      'email': 'owner@example.test',
      'permissions': ['inventory.view', 'inventory.view_valuation', 'dashboard.view'],
      'companies': [
        {'id': 1, 'name': 'Cedarline', 'currency_code': 'KWD', 'accent_color': '#1D4ED8'},
        {'id': 2, 'name': 'شركة النهضة', 'currency_code': 'AED', 'accent_color': '#B45309'},
      ],
      'must_change_password': false,
      'two_factor_enabled': true,
    },
  };

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');
    if (breaksAtTheHead && request.url.queryParameters['per_page'] == '1') {
      return http.StreamedResponse(Stream.value(utf8.encode('{}')), 500);
    }

    return switch (path) {
      '/auth/me' => _json(_me, request),
      '/inventory/by-item' => _json(body, request),
      '/analytics/metrics' => _json(_registry, request),
      // Two warehouses, so the picker appears; the point of these tests is the rows.
      '/inventory/warehouses' => _json({'data': warehouses, 'meta': <String, dynamic>{}}, request),
      _ => _json({'data': <dynamic>[], 'meta': <String, dynamic>{}}, request),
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

/// Exact decimal addition, for the test only.
///
/// Deliberately written here and nowhere in `lib/`: the invariant under test is that the
/// server's parts add to the server's whole, and the way to test that honestly is to add them
/// up somewhere the production code cannot. Scaled integers rather than doubles, because
/// `0.1 + 0.2` is the reason this whole feature carries its figures as strings.
BigInt _scaled(String decimal, int scale) {
  final negative = decimal.startsWith('-');
  final digits = negative ? decimal.substring(1) : decimal;
  final parts = digits.split('.');
  final fraction = (parts.length > 1 ? parts[1] : '').padRight(scale, '0');
  final value = BigInt.parse('${parts[0]}$fraction');

  return negative ? -value : value;
}

/// Whether `parts` add to `whole`, exactly, at six decimal places — the column's own scale.
bool addsUp(Iterable<String> parts, String whole) {
  const scale = 6;
  final sum = parts.fold(BigInt.zero, (total, part) => total + _scaled(part, scale));

  return sum == _scaled(whole, scale);
}

void main() {
  group('the payload', () {
    test('an item total is exactly the sum of its places, and nothing adds it up on the phone', () {
      final item = StockItem.from(
        _item(
          onHand: '1797.5',
          places: [
            _place(id: 11, name: 'Main Warehouse', onHand: '1200.25'),
            _place(id: 35, name: 'Jebel Ali DC', onHand: '500.25'),
            _place(onHand: '97'),
          ],
        ),
      );

      // The server's parts against the server's whole.
      expect(addsUp(item.places.map((place) => place.onHand), item.onHand), isTrue);

      // And the figure the row prints is that string, carried rather than recomputed: a
      // quantity re-derived from a `double` would not come back as the same digits.
      expect(item.onHand, '1797.5');
      expect(item.places.map((place) => place.onHand), ['1200.25', '500.25', '97']);
    });

    test("a warehouse holding none of the item is absent, not a place reading nought", () {
      final item = StockItem.from(
        _item(
          onHand: '40',
          places: [_place(id: 11, name: 'Main Warehouse', onHand: '40')],
        ),
      );

      // One of the reader's seven warehouses holds it. The other six are not in the payload
      // and nothing here invents them: Odoo writes no quant for a product that has never been
      // in a location, so their absence is the mirror having nothing to say — not a nought.
      expect(item.places, hasLength(1));
      expect(placesOf(item), hasLength(1));

      final held = coverage(item, _meta());
      expect(held?.named, 1);
      expect(held?.total, 7);
    });

    test('without a warehouse count, coverage says nothing rather than claiming completeness', () {
      final item = StockItem.from(
        _item(
          onHand: '40',
          places: [_place(id: 11, name: 'Main', onHand: '40')],
        ),
      );

      // The fallback a caller would reach for is the number of places, and "held in 1 of 1"
      // asserts that the breakdown is exhaustive — the one claim it cannot make.
      expect(coverage(item, const {}), isNull);
      expect(coverage(item, null), isNull);
    });

    test('stock the mirror could not place is a place of its own, never dropped', () {
      final item = StockItem.from(
        _item(
          onHand: '137',
          places: [
            _place(id: 11, name: 'Main Warehouse', onHand: '40'),
            _place(onHand: '97'),
          ],
        ),
      );

      expect(item.hasUnplacedStock, isTrue);
      expect(item.places.last.isUnplaced, isTrue);
      expect(item.places.last.warehouse, isNull);
      expect(placeKey(item.places.last), 'unplaced');
      // Still inside the total, which is the reason it may not be dropped: the company figure
      // counts it, and a breakdown without it would disagree with the figure above it.
      expect(addsUp(item.places.map((place) => place.onHand), item.onHand), isTrue);
    });

    test('a withheld valuation keeps its reason and has no amount', () {
      for (final reason in ['not_recorded', 'mixed_currencies']) {
        final item = StockItem.from(
          _item(
            onHand: '40',
            places: [_place(id: 11, name: 'Main', onHand: '40')],
            value: {'amount': null, 'currency': null, 'unavailable_reason': reason},
          ),
        );

        expect(item.value, isNotNull);
        expect(item.value!.isAvailable, isFalse);
        expect(item.value!.amount, isNull);
        expect(item.value!.unavailableReason, reason);
      }
    });

    test('a reader who may not see valuation gets no value block at all', () {
      final item = StockItem.from(
        _item(
          onHand: '40',
          places: [_place(id: 11, name: 'Main', onHand: '40')],
          withValue: false,
        ),
      );

      // Absent, not withheld: the two are different states and the row reads differently for
      // each — nothing at all against a named reason.
      expect(item.value, isNull);
    });

    test('a bar is never drawn for a figure it cannot be drawn for', () {
      expect(shareOf('0', '100'), 0);
      expect(shareOf('-40', '100'), 0, reason: 'a bar cannot be drawn backwards');
      expect(shareOf('40', '0'), 0, reason: 'nothing is a share of nought');
      expect(shareOf(null, '100'), 0);
      expect(shareOf('not a number', '100'), 0);
      // A real holding is never invisible, and never past full.
      expect(shareOf('0.0001', '100000'), 1);
      expect(shareOf('150', '100'), 100);
      expect(shareOf('50', '100'), 50);
    });

    test('the figure keys come from the response and are not written on the phone', () {
      expect(figureKeys(_meta()), ['stock_quantity', 'reserved_quantity', 'available_quantity']);
      // An older answer that names none gets no disclosure rather than a guessed one.
      expect(figureKeys(const {}), isEmpty);
      expect(figureKeys(null), isEmpty);
    });

    test('locations are shown only where they say more than the line above them', () {
      final one = StockPlace.from(
        _place(id: 11, name: 'Main', onHand: '40', locations: [_location('WH1/Stock', '40')]),
      );
      final unnamed = StockPlace.from(
        _place(
          id: 11,
          name: 'Main',
          onHand: '40',
          locations: [
            {
              'id': null,
              'name': null,
              'on_hand': '40',
              'reserved': '0',
              'free_to_use': '40',
              'lot_count': 0,
            },
          ],
        ),
      );
      final several = StockPlace.from(
        _place(
          id: 11,
          name: 'Main',
          onHand: '40',
          locations: [_location('WH1/Stock/A', '25'), _location('WH1/Stock/B', '15')],
        ),
      );

      expect(hasUsefulLocations(one), isTrue, reason: 'a named shelf says where in the store');
      expect(hasUsefulLocations(unnamed), isFalse);
      expect(hasUsefulLocations(several), isTrue);
      expect(hasUsefulLocations(StockPlace.from(_place(onHand: '97'))), isFalse);
    });

    test('the registry is read into the shape the figure hints already speak', () {
      final catalogue = MetricRegistryCatalogue.from(_registry);
      final onHand = catalogue.definitions.firstWhere((e) => e.key == 'stock_quantity');

      // The registry's own words, in the registry's own two languages. Nothing translated here.
      expect(onHand.name, 'Stock on hand');
      expect(onHand.nameAr, 'المخزون المتاح');
      expect(
        onHand.say('formula', 'ar'),
        'الكمية الموجودة في مواقع التخزين الداخلية كما سجَّلتها آخر مزامنة.',
      );
      expect(onHand.say('source', 'en'), 'Stock held in internal locations.');

      // The enumerations are deliberately not carried across: this app has no phrases for
      // them, and `as_of_last_sync` printed raw to an Arabic reader is worse than silence.
      expect(onHand.say('date_basis', 'ar'), isNull);
      expect(onHand.say('currency', 'ar'), isNull);

      expect(
        catalogue.definitions.map((e) => e.key),
        containsAll(['stock_quantity', 'reserved_quantity', 'available_quantity']),
      );
    });
  });

  group('the label that produced the question', () {
    test('quantity on hand is no longer called "available" in Arabic', () {
      const arabic = Strings(Locale('ar'));

      // The figure is on hand, BEFORE reservations. «المتوفرة» reads as available-to-use,
      // which is a different figure the same module publishes — one word naming two figures on
      // two screens, and half of why the owner asked what the number was.
      expect(arabic('kpi.quantity_on_hand'), 'الكمية الموجودة فعلياً');
      expect(arabic('kpi.quantity_on_hand'), isNot(contains('المتوفرة')));

      // And the three are each said in their own words, the same words the web uses.
      expect(arabic('stock.onHand'), 'الموجود فعلياً');
      expect(arabic('stock.reserved'), 'المحجوز');
      expect(arabic('stock.freeToUse'), 'المتاح للاستخدام');
    });
  });

  group('the screen', () {
    late AuthController auth;
    late FiltersController filters;
    late _Client client;

    Future<void> start(Map<String, dynamic> body) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'en',
      });
      client = _Client(body: body);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      await auth.bootstrap(biometricRequired: false);
      filters = FiltersController()
        ..available = const [
          Company(id: 1, name: 'Cedarline', displayName: 'Cedarline', color: '#1D4ED8'),
          Company(id: 2, name: 'شركة النهضة', displayName: 'شركة النهضة', color: '#B45309'),
        ];
    }

    Future<void> open(WidgetTester tester, {String locale = 'en'}) async {
      // Tall enough that the note, the first row and its opened panel are all built; a
      // ListView does not build what is off screen.
      tester.view.physicalSize = const Size(900, 2600);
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
          home: StockScreen(auth: auth, filters: filters),
        ),
      );
      for (var i = 0; i < 10; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    /// Presses a shelf, or one of the three views.
    Future<void> press(WidgetTester tester, String says) async {
      await tester.tap(find.text(says).first);
      for (var i = 0; i < 10; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    Future<void> openFirstRow(WidgetTester tester) async {
      await tester.tap(
        find.descendant(of: find.byType(StockItemRow).first, matching: find.byType(EntryRow)).first,
      );
      for (var i = 0; i < 10; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('opens on the item breakdown and asks the by-item endpoint for it', (tester) async {
      await start({
        'data': [
          _item(
            onHand: '1797',
            reserved: '65',
            freeToUse: '1732',
            places: [
              _place(id: 11, name: 'Main Warehouse', code: 'WH1', onHand: '1200', lots: 2),
              _place(id: 35, name: 'Jebel Ali DC', code: 'WH2', onHand: '597'),
            ],
          ),
        ],
        'meta': _meta(),
      });
      await open(tester);

      // The rows are asked for once; what else is asked is one count for each shelf over them, and nothing beside.
      final asked = client.queriesFor('/inventory/by-item');
      final query = asked.where((one) => one['per_page'] == '25').single;
      final shelves = asked.where((one) => one != query).toList();
      expect([for (final one in shelves) one['warehouse_id']], unorderedEquals(['11', '35']));
      expect(shelves.every((one) => one['per_page'] == '1' && one['page'] == '1'), isTrue);
      expect(client.queriesFor('/inventory/lots'), hasLength(1));
      expect(query['sort'], 'quantity');
      expect(query['direction'], 'desc');
      // The server filters the SUM rather than each quant, which is why the screen sends this
      // rather than deciding for itself which rows are "in stock".
      expect(query['in_stock_only'], '1');

      // The quant list is not asked for until it is chosen.
      expect(client.queriesFor('/inventory/balances'), isEmpty);

      expect(find.byType(StockItemRow), findsOneWidget);
      expect(find.text('Vitalis Multivitamin 60 Caps'), findsOneWidget);
      // On hand and free to use, each under its own name: the complaint was a figure that did
      // not say which of the three it was.
      expect(find.text('On hand'), findsWidgets);
      expect(find.text('1,732 free to use'), findsOneWidget);
      expect(find.textContaining('Places: 2'), findsOneWidget);
    });

    testWidgets('what stands over the rows says that it did not come, and can be asked again', (
      tester,
    ) async {
      await start({
        'data': [
          _item(
            onHand: '40',
            places: [_place(id: 35, name: 'Jebel Ali DC', onHand: '40')],
          ),
        ],
        'meta': _meta(),
      });
      client.breaksAtTheHead = true;
      await open(tester);

      // The rows stand all the same, and so does each shelf by its name.
      expect(find.text('Vitalis Multivitamin 60 Caps'), findsOneWidget);
      expect(find.text('Main Warehouse'), findsOneWidget);
      expect(find.text('Something went wrong'), findsOneWidget);

      client
        ..breaksAtTheHead = false
        ..asked.clear();
      await press(tester, 'Try again');
      expect(find.text('Something went wrong'), findsNothing);
      expect(client.rowsAsked('/inventory/by-item'), isEmpty, reason: 'the rows are here');
      expect(client.queriesFor('/inventory/by-item'), hasLength(2));
      expect(client.queriesFor('/inventory/lots'), hasLength(1));
    });

    testWidgets('a house without a warehouse is told of none, and nothing waits for one', (
      tester,
    ) async {
      await start({
        'data': [_item(onHand: '40', places: const [])],
        'meta': _meta(),
      });
      client.warehouses = const [];
      await open(tester);

      expect(find.byType(StockItemRow), findsOneWidget);
      expect(find.text('Items in each warehouse'), findsNothing);
      expect(find.byType(Shape), findsNothing);
    });

    testWidgets('more warehouses than have a shelf are told together, and one is picked by name', (
      tester,
    ) async {
      await start({
        'data': [
          _item(
            onHand: '40',
            places: [_place(id: 35, name: 'Jebel Ali DC', onHand: '40')],
          ),
        ],
        'meta': _meta(),
      });
      client.warehouses = [
        for (var id = 31; id < 41; id++)
          {'id': id, 'name': 'Store $id', 'code': 'S$id', 'company_id': 1},
      ];
      await open(tester);

      // Not one of the ten is counted for itself, and what is past its day is asked for all the same.
      expect(client.queriesFor('/inventory/by-item'), hasLength(1));
      expect(client.queriesFor('/inventory/lots'), hasLength(1));
      expect(find.text('Items in each warehouse'), findsNothing);
      expect(find.text('All warehouses'), findsWidgets);
    });

    testWidgets('the row says which company the figures belong to', (tester) async {
      await start({
        'data': [
          _item(
            onHand: '40',
            places: [_place(id: 11, name: 'Main Warehouse', onHand: '40')],
          ),
          _item(
            companyId: 2,
            productId: 5744,
            name: 'Vitalis Multivitamin 60 Caps',
            sku: 'VTL-0105',
            onHand: '12',
            places: [_place(id: 35, name: 'Jebel Ali DC', onHand: '12')],
            value: {'amount': null, 'currency': null, 'unavailable_reason': 'not_recorded'},
          ),
        ],
        'meta': _meta(total: 2),
      });
      await open(tester);

      // Two companies hold a product of the same name: without the label the rows read as the
      // same line twice, which is the first of the owner's four complaints.
      // `textContaining`, because the name stands on the quiet line of its row beside the code.
      expect(find.textContaining('Cedarline'), findsOneWidget);
      expect(find.textContaining('شركة النهضة'), findsOneWidget);
    });

    testWidgets('narrowing to one company narrows the list, not only the label', (tester) async {
      await start({
        'data': [
          _item(
            onHand: '40',
            places: [_place(id: 11, name: 'Main', onHand: '40')],
          ),
        ],
        'meta': _meta(),
      });
      filters.companyIds = {2};
      await open(tester);

      // Until this round the screen sent no company narrowing at all, so the filter sheet
      // could say one company while the list went on showing every company's shelves. With
      // the label on each row that would read as the label contradicting the filter.
      // `companies[]`, repeated, which is the shape `ResolveCompanyContext` reads.
      expect(client.rowsAsked('/inventory/by-item').last['companies[]'], '2');

      // The period is deliberately NOT sent: a stock position is a snapshot of what is on the
      // shelf now and has no period, and sending a range would invite the reader to think it
      // answered to one.
      expect(client.rowsAsked('/inventory/by-item').last.containsKey('range'), isFalse);
    });

    testWidgets('one company in view gets no label on every row', (tester) async {
      await start({
        'data': [
          _item(
            onHand: '40',
            places: [_place(id: 11, name: 'Main', onHand: '40')],
          ),
        ],
        'meta': _meta(),
      });
      // Narrowed to one company: the same chip on every row is no information and costs a line
      // of a card a phone does not have to spare.
      filters.companyIds = {1};
      await open(tester);

      expect(find.text('Vitalis Multivitamin 60 Caps'), findsOneWidget);
      expect(find.textContaining('Cedarline'), findsNothing);
    });

    testWidgets('the panel names every place and no warehouse that holds none of it', (
      tester,
    ) async {
      await start({
        'data': [
          _item(
            onHand: '1797',
            reserved: '65',
            freeToUse: '1732',
            places: [
              _place(
                id: 11,
                name: 'Main Warehouse',
                code: 'WH1',
                onHand: '1200',
                reserved: '65',
                freeToUse: '1135',
                locations: [_location('WH1/Stock/A', '700'), _location('WH1/Stock/B', '500')],
              ),
              _place(id: 35, name: 'Jebel Ali DC', code: 'WH2', onHand: '597'),
            ],
          ),
        ],
        'meta': _meta(),
      });
      await open(tester);
      await openFirstRow(tester);

      // `findsWidgets`: the warehouse picker above the list offers the same two names, so
      // what matters here is that each place is drawn, not that the name appears once.
      expect(find.text('Main Warehouse'), findsWidgets);
      expect(find.text('Jebel Ali DC'), findsWidgets);
      expect(find.text('WH1/Stock/A'), findsOneWidget);
      expect(find.text('WH1/Stock/B'), findsOneWidget);

      // Two of the seven, said as such — and no row, and no zero, for the other five.
      expect(find.textContaining('Held in 2 of 7 recorded warehouses'), findsOneWidget);
      expect(find.text('0'), findsNothing);
      expect(find.text('0.00'), findsNothing);

      // The total on the panel is the server's figure for the item, with no places after the point where it has none.
      expect(find.text('1,797'), findsWidgets);
      expect(find.text('1,200'), findsOneWidget);
      expect(find.text('597'), findsOneWidget);
    });

    testWidgets('unplaced stock is shown last, named, and explained', (tester) async {
      await start({
        'data': [
          _item(
            onHand: '137',
            places: [
              _place(id: 11, name: 'Main Warehouse', onHand: '40'),
              _place(onHand: '97'),
            ],
          ),
        ],
        'meta': _meta(),
      });
      await open(tester);

      // Before the row is even opened, so a reader scanning the list knows the breakdown
      // beneath it is qualified.
      expect(find.text('Part of it unplaced'), findsOneWidget);

      await openFirstRow(tester);

      expect(find.text('No warehouse recorded'), findsOneWidget);
      expect(find.textContaining('could not reach the warehouse it belongs to'), findsOneWidget);
      // It is real stock inside the total, so it is a figure and not a gap.
      expect(find.text('97'), findsOneWidget);
    });

    testWidgets('a withheld valuation reads as its reason, never as a figure', (tester) async {
      await start({
        'data': [
          _item(
            onHand: '40',
            places: [_place(id: 11, name: 'Main Warehouse', onHand: '40')],
            value: {'amount': null, 'currency': null, 'unavailable_reason': 'mixed_currencies'},
          ),
        ],
        'meta': _meta(),
      });
      await open(tester);

      await openFirstRow(tester);

      expect(find.text('Priced in more than one currency'), findsOneWidget);
      // Not nought, and not a bare dash either: adding figures across units of account is the
      // money equivalent of adding kilograms to pieces, and the row says so.
      // The one nought is what is reserved.
      expect(find.text('0'), findsOneWidget);
      expect(find.text('0.00'), findsNothing);
      expect(find.text('AED 0.00'), findsNothing);
    });

    testWidgets('a value short of some of its records says how many', (tester) async {
      await start({
        'data': [
          _item(
            onHand: '40',
            places: [_place(id: 11, name: 'Main Warehouse', onHand: '40')],
            value: {
              'amount': '1200.50',
              'currency': 'AED',
              'currency_decimals': 2,
              'rows_without_value': 3,
              'unavailable_reason': null,
            },
          ),
        ],
        'meta': _meta(),
      });
      await open(tester);

      await openFirstRow(tester);

      // Two decimals, because the server said the currency takes two — never a literal three,
      // which is the dinar's and not a dirham's.
      expect(find.textContaining('1,200.50'), findsOneWidget);
      expect(find.text('3 records not priced'), findsOneWidget);
    });

    testWidgets('the disclosure explains the figures the server said it was showing', (
      tester,
    ) async {
      await start({
        'data': [
          _item(
            onHand: '40',
            places: [_place(id: 11, name: 'Main Warehouse', onHand: '40')],
          ),
        ],
        'meta': _meta(),
      });
      await open(tester);
      await openFirstRow(tester);

      expect(find.text('What do these figures mean?'), findsOneWidget);

      await tester.tap(find.byIcon(Signs.info).first);
      for (var i = 0; i < 10; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      // The registry's own entries for the three ids `meta.figures` named — not prose written
      // on the phone, and not the dashboard's catalogue, which carries none of the three.
      expect(find.text('stock_quantity'), findsOneWidget);
      expect(find.text('reserved_quantity'), findsOneWidget);
      expect(find.text('available_quantity'), findsOneWidget);
      expect(find.text('Stock on hand less what is reserved against orders.'), findsOneWidget);
    });

    testWidgets('an Arabic reader reads the same breakdown in Arabic', (tester) async {
      await start({
        'data': [
          _item(
            onHand: '137',
            places: [
              _place(id: 11, name: 'Main Warehouse', onHand: '40'),
              _place(onHand: '97'),
            ],
          ),
        ],
        'meta': _meta(),
      });
      await open(tester, locale: 'ar');

      expect(find.text('أرصدة المخزون'), findsOneWidget);
      // Which of the three questions the screen is answering stands on its black piece, beside the other two.
      expect(find.text('حسب الصنف'), findsOneWidget);
      expect(find.text('جزء منه بلا مستودع'), findsOneWidget);
      // The server writes its scope sentence in both languages; the phone shows the reader's
      // own rather than translating one of its own. It stands behind its name at the
      // foot of the shelves.
      await tester.tap(find.text('ما يُحتسب'));
      for (var i = 0; i < 6; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
      expect(find.textContaining('وهذا غير القول بأن رصيده صفر'), findsOneWidget);
      Navigator.of(tester.element(find.textContaining('وهذا غير القول بأن رصيده صفر'))).pop();
      for (var i = 0; i < 6; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      await openFirstRow(tester);
      expect(find.text('بلا مستودع مسجَّل'), findsOneWidget);
      expect(find.text('الموجود فعلياً'), findsWidgets);
      expect(find.text('المتاح للاستخدام'), findsWidgets);
    });

    testWidgets('the warehouse filter narrows the item list and survives the switch to shelves', (
      tester,
    ) async {
      await start({
        'data': [
          _item(
            onHand: '40',
            places: [_place(id: 35, name: 'Jebel Ali DC', onHand: '40')],
          ),
        ],
        'meta': _meta(),
      });
      await open(tester);

      // Each warehouse is a shelf that is pressed, and the three views stand beside each other over them.
      await press(tester, 'Jebel Ali DC');
      expect(client.rowsAsked('/inventory/by-item').last['warehouse_id'], '35');

      // Both stock views honour it, so moving between them carries the reader's question.
      await press(tester, 'By location');
      expect(client.rowsAsked('/inventory/balances').last['warehouse_id'], '35');

      // A batch's expiry belongs to the batch and not to the shelf it stands on, and
      // `/inventory/lots` has no warehouse to filter by.
      await press(tester, 'Batches');
      expect(client.rowsAsked('/inventory/lots').last.containsKey('warehouse_id'), isFalse);
    });
  });

  group('nothing in the feature adds a quantity up', () {
    test('no widget of this feature sums or re-derives a quantity', () {
      /*
       * The guard the web's `places.test.mjs` holds on its own module, read the same way: by
       * reading the source. A figure on this screen is the server's decimal string, and the
       * moment one is summed or re-derived on the phone the breakdown stops reconciling
       * against Odoo and against the tile above it.
       *
       * `shareOf` is the one deliberate exception and is excluded by name: it parses to a
       * double to work out how wide to paint a bar, which is paint and not a figure, and it
       * says so where it is written.
       */
      for (final path in [
        'lib/ui/widgets/inventory/places.dart',
        'lib/ui/widgets/inventory/item_places.dart',
        'lib/ui/widgets/inventory/stock_item_row.dart',
        'lib/models/stock_items.dart',
      ]) {
        final source = File(path).readAsStringSync();
        final body = path.endsWith('places.dart') && !path.endsWith('item_places.dart')
            // Everything after `shareOf`'s own body.
            ? source.substring(source.indexOf('coverage('))
            : source;

        for (final banned in ['double.parse', 'double.tryParse', '.fold(', '.reduce(']) {
          expect(
            body.contains(banned),
            isFalse,
            reason: '$path uses $banned — a quantity on this screen is never computed here',
          );
        }
      }
    });

    test('the model carries every quantity as the string it arrived as', () {
      final item = StockItem.from(
        _item(
          onHand: '1797.123456',
          places: [_place(id: 11, name: 'Main', onHand: '1797.123456')],
        ),
      );

      // All six decimal places, unrounded: the column's own scale, which is what makes the
      // parts add to the whole exactly.
      expect(item.onHand, '1797.123456');
      expect(Decimal.tryParse(item.onHand)?.scale, 6);
    });
  });
}
