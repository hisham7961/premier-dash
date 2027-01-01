/// Brands on the handset — V3 §46.
///
/// The screen's one real risk is a silent restatement of history. A brand is a dimension that
/// past figures were cut by, so deleting one that products carry would change every one of
/// those figures without saying so. The server refuses that; these tests are about the
/// handset refusing it *first*, offering the deactivation the owner actually wanted, and never
/// sending the delete at all. The rest is the ordinary care a write screen owes: a reader who
/// may not manage brands is offered nothing to press, and a rule is not removed without being
/// named.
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
import 'package:premier_dashboard/models/brands.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show Act, Digits;
import 'package:premier_dashboard/ui/widgets/primitives.dart' show isolated;
import 'package:premier_dashboard/ui/screens/brands_screen.dart';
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

/// A button inside the open sheet, not the identically-worded one of the row behind it.
Finder _sheetButton(String label) =>
    find.descendant(of: find.byType(BottomSheet), matching: find.widgetWithText(Act, label));

/// Opens the row of a brand, and presses what can be done with it.
Future<void> _press(WidgetTester tester, String brand, String act) async {
  await tester.tap(find.text(brand).first);
  await tester.pumpAndSettle();
  await tester.tap(find.widgetWithText(Act, act));
  await tester.pumpAndSettle();
}

/// A figure, as it is read.
Finder _count(String digits) =>
    find.byWidgetPredicate((one) => one is Digits && '${one.value}' == digits.replaceAll(',', ''));

/// One sent request, kept so a test can assert what the screen did *not* send as readily as
/// what it did.
typedef _Sent = ({String method, String path, Map<String, dynamic> body});

class _BrandsClient extends http.BaseClient {
  _BrandsClient({this.withoutManagePermission = false});

  /// Serves the owner fixture with `products.manage_brands` taken away, which is how a
  /// finance reader or a salesperson sees this screen.
  final bool withoutManagePermission;

  /// What the server answers to the next act in place of doing it.
  String? refusal;

  /// A house with products and not one brand.
  bool isBare = false;

  final List<_Sent> sent = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    if (request.method != 'GET') {
      final raw = request is http.Request && request.body.isNotEmpty ? request.body : '{}';
      sent.add((method: request.method, path: path, body: jsonDecode(raw) as Map<String, dynamic>));

      if (refusal case final words?) {
        return _reply(request, {
          'code': 'validation_failed',
          'message': words,
        }, status: 422);
      }

      return _reply(request, {
        'data': <String, dynamic>{'id': 9},
      });
    }

    if (path == '/admin/brands') {
      return _reply(
        request,
        isBare
            ? {
                'data': <dynamic>[],
                'meta': {
                  'unassigned_products': 91,
                  'match_types': ['sku_prefix'],
                },
              }
            : _fixture('admin-brands'),
      );
    }

    if (path == '/auth/me') {
      final me = _fixture('me');
      if (!withoutManagePermission) return _reply(request, me);

      final data = Map<String, dynamic>.from(me['data'] as Map);
      final user = Map<String, dynamic>.from(data['user'] as Map);
      user['is_owner'] = false;
      user['permissions'] = [
        for (final permission in user['permissions'] as List)
          if (permission != 'products.manage_brands') permission,
      ];
      data['user'] = user;

      return _reply(request, {...me, 'data': data});
    }

    final body =
        path == '/companies' && File('../tools/screens/fixtures/companies.json').existsSync()
        ? _fixture('companies')
        : {'data': <dynamic>[], 'meta': <String, dynamic>{}};

    return _reply(request, body);
  }

  http.StreamedResponse _reply(
    http.BaseRequest request,
    Map<String, dynamic> body, {
    int status = 200,
  }) => http.StreamedResponse(
    Stream.value(utf8.encode(jsonEncode(body))),
    status,
    headers: {'content-type': 'application/json', contractHeader.toLowerCase(): '${Env.contract}'},
    request: request,
  );
}

void main() {
  group('the book', () {
    test('reads the brands, their rules and what nothing claims', () {
      final book = BrandBook.from(_fixture('admin-brands'));

      expect(book.brands, hasLength(3));
      expect(book.unassignedProducts, 187);
      expect(book.matchTypes, contains('sku_prefix'));

      final first = book.brands.first;
      expect(first.productCount, 1284);
      expect(first.colour, '#4F46E5');
      expect(first.isActive, isTrue);
      expect(first.rules.map((rule) => rule.matchType), ['sku_prefix', 'name_contains']);
      expect(first.rules.first.matchValue, 'PCP-');
    });

    test('a brand with no Arabic name and no colour says so rather than inventing either', () {
      final book = BrandBook.from(_fixture('admin-brands'));
      final unbranded = book.brands.firstWhere((brand) => brand.slug == 'unbranded');

      expect(unbranded.nameAr, isNull);
      expect(unbranded.colour, isNull);
      expect(unbranded.isActive, isFalse);
      expect(unbranded.rules, isEmpty);
      // The fallback is the name that exists, in either language — not an empty label.
      expect(unbranded.label('ar'), 'Unbranded');
      expect(unbranded.label('en'), 'Unbranded');
    });

    test('a brand with an Arabic name uses it for an Arabic reader', () {
      final book = BrandBook.from(_fixture('admin-brands'));

      expect(book.brands.first.label('ar'), 'بريمير كير للمستحضرات الصيدلانية');
      expect(book.brands.first.label('en'), 'Cedarline Pharmaceuticals');
    });
  });

  group('the screen', () {
    late AuthController auth;
    late _BrandsClient client;

    Future<void> start({bool withoutManagePermission = false}) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'en',
      });

      client = _BrandsClient(withoutManagePermission: withoutManagePermission);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, {String locale = 'en'}) async {
      tester.view.physicalSize = const Size(900, 4800);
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
          home: BrandsScreen(auth: auth),
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('lists the brands with their counts, rules and what nothing claims', (
      tester,
    ) async {
      await start();
      await open(tester);

      expect(find.text('Brands'), findsOneWidget);
      expect(find.text('Cedarline Pharmaceuticals'), findsOneWidget);
      expect(_count('1,284'), findsOneWidget);
      // What nothing claims leads the page, over every product as a dot; the field is heard as one sentence.
      expect(find.text('Products without a brand'), findsOneWidget);
      expect(_count('187'), findsOneWidget);
      expect(find.text('Each dot is 10 products.'), findsOneWidget);
      expect(
        find.bySemanticsLabel(
          'Products without a brand: 187, Cedarline Pharmaceuticals: 1,284, Gulf Medical Supplies: 412',
        ),
        findsOneWidget,
      );

      // A rule is shown as the sentence it is, not as its database column — and its value is
      // isolated, so `PCP-` does not become `-PCP` for an Arabic reader.
      expect(find.textContaining('SKU starts with'), findsOneWidget);
      expect(find.textContaining(isolated('PCP-')), findsOneWidget);

      // The deactivated brand reads as deactivated in a word, never by colour alone.
      expect(find.text('Inactive'), findsOneWidget);

      // And the standing caveat, which no scroll position hides.
      expect(find.textContaining('Nothing here is written to Odoo'), findsOneWidget);
    });

    testWidgets('deleting a brand products carry never reaches the server', (tester) async {
      await start();
      await open(tester);

      // The first card is the 1,284-product brand; its delete must not become a request.
      await _press(tester, 'Cedarline Pharmaceuticals', 'Delete');

      expect(find.text('This brand cannot be deleted'), findsOneWidget);
      expect(find.textContaining('1,284 products carry it'), findsOneWidget);
      expect(find.textContaining('would change every past figure'), findsOneWidget);

      // Walking away sends nothing at all.
      await tester.tap(_sheetButton('Cancel'));
      await tester.pumpAndSettle();

      expect(client.sent, isEmpty);
    });

    testWidgets('and offers the deactivation the owner wanted instead', (tester) async {
      await start();
      await open(tester);

      await _press(tester, 'Cedarline Pharmaceuticals', 'Delete');

      // The offered action is the one that will work, and it is a PATCH, not a DELETE.
      await tester.tap(_sheetButton('Deactivate'));
      await tester.pumpAndSettle();

      expect(client.sent, hasLength(1));
      expect(client.sent.single.method, 'PATCH');
      expect(client.sent.single.path, '/admin/brands/1');
      expect(client.sent.single.body, {'is_active': false});

      // Said plainly, including the part that matters: the old reports still read the same.
      expect(find.text('Brand deactivated. Past reports still read the same.'), findsOneWidget);
    });

    testWidgets('a brand no product carries is deleted, once, after being named', (tester) async {
      await start();
      await open(tester);

      // The third card is `Unbranded`, at nought products.
      await _press(tester, 'Unbranded', 'Delete');

      expect(find.text('Delete this brand?'), findsOneWidget);
      expect(find.textContaining('No product carries “Unbranded”'), findsOneWidget);
      expect(client.sent, isEmpty);

      await tester.tap(_sheetButton('Delete'));
      await tester.pumpAndSettle();

      expect(client.sent.map((request) => request.method), ['DELETE']);
      expect(client.sent.single.path, '/admin/brands/3');
      expect(find.text('Brand deleted.'), findsOneWidget);
    });

    testWidgets('removing a rule names the rule before removing it', (tester) async {
      await start();
      await open(tester);

      await tester.tap(find.text('Cedarline Pharmaceuticals'));
      await tester.pumpAndSettle();
      await tester.tap(find.byTooltip(RegExp('^Remove rule')).first);
      await tester.pumpAndSettle();

      expect(find.text('Remove this rule?'), findsOneWidget);
      expect(find.textContaining('claimed only by “PCP-”'), findsOneWidget);

      await tester.tap(_sheetButton('Remove rule'));
      await tester.pumpAndSettle();

      expect(client.sent, hasLength(1));
      expect(client.sent.single.method, 'DELETE');
      expect(client.sent.single.path, '/admin/brands/1/mappings/11');
    });

    testWidgets('a rule that is refused stays in its sheet with what the server said', (
      tester,
    ) async {
      await start();
      await open(tester);
      await _press(tester, 'Gulf Medical Supplies', 'Add a rule');

      // Nothing to look for is said at the field, and nothing travels.
      await tester.tap(_sheetButton('Save'));
      await tester.pumpAndSettle();
      expect(find.text('A rule needs something to match.'), findsOneWidget);
      expect(client.sent, isEmpty);

      client.refusal = 'This rule is there already.';
      await tester.tap(find.text('Name contains').last);
      await tester.enterText(find.byType(TextField), 'Gauze');
      await tester.tap(_sheetButton('Save'));
      await tester.pumpAndSettle();
      expect(find.text('This rule is there already.'), findsOneWidget);
      expect(find.text('Gauze'), findsOneWidget);

      client.refusal = null;
      await tester.tap(_sheetButton('Save'));
      await tester.pumpAndSettle();
      expect(client.sent.last.path, '/admin/brands/2/mappings');
      expect(client.sent.last.body['match_type'], 'name_contains');
      expect(client.sent.last.body['match_value'], 'Gauze');
      expect(find.text('Rule added.'), findsOneWidget);
    });

    testWidgets(
      'a brand is changed with what was kept of it, and its order is asked for where it is wrong',
      (tester) async {
        await start();
        await open(tester);
        await _press(tester, 'Gulf Medical Supplies', 'Edit');

        await tester.tap(
          find.descendant(of: find.byType(BottomSheet), matching: find.text('Order')),
        );
        await tester.pumpAndSettle();
        await tester.enterText(find.byType(TextField).last, '1000');
        await tester.tap(_sheetButton('Save'));
        await tester.pumpAndSettle();
        expect(find.text('Between 0 and 999.'), findsOneWidget);
        expect(client.sent, isEmpty);

        await tester.enterText(find.byType(TextField).last, '30');
        await tester.tap(find.bySemanticsLabel('#BE185D'));
        await tester.tap(_sheetButton('Save'));
        await tester.pumpAndSettle();
        expect(client.sent.single.method, 'PATCH');
        expect(client.sent.single.path, '/admin/brands/2');
        expect(client.sent.single.body, containsPair('name', 'Gulf Medical Supplies'));
        expect(client.sent.single.body, containsPair('color', '#BE185D'));
        expect(client.sent.single.body, containsPair('sort_order', 30));
        expect(find.text('Brand saved.'), findsOneWidget);
      },
    );

    testWidgets('without one brand the page opens on what is left and on the act that begins', (
      tester,
    ) async {
      await start();
      client.isBare = true;
      await open(tester);

      expect(_count('91'), findsOneWidget);
      expect(find.text('No brands yet'), findsOneWidget);
      // Once, on the page and not at its foot as well.
      expect(find.widgetWithText(Act, 'New brand'), findsOneWidget);
    });

    testWidgets('a reader who may not manage brands is offered nothing to press', (tester) async {
      await start(withoutManagePermission: true);
      await open(tester);

      // The figures are still theirs to read — brands cut the sales they are allowed to see.
      expect(find.text('Cedarline Pharmaceuticals'), findsOneWidget);
      expect(_count('1,284'), findsOneWidget);
      expect(find.textContaining('SKU starts with'), findsOneWidget);

      await tester.tap(find.text('Cedarline Pharmaceuticals'));
      await tester.pumpAndSettle();
      expect(find.textContaining('SKU starts with'), findsOneWidget);

      // Every way of changing one is gone, rather than present and failing at the server.
      expect(find.text('New brand'), findsNothing);
      expect(find.text('Add a rule'), findsNothing);
      expect(find.text('Edit'), findsNothing);
      expect(find.byTooltip(RegExp('Remove rule')), findsNothing);
      // Including the two that end something, which are not merely disabled.
      expect(find.text('Deactivate'), findsNothing);
      expect(find.text('Delete'), findsNothing);
    });

    testWidgets('reads in Arabic with the Arabic names and isolated figures', (tester) async {
      await start();
      await open(tester, locale: 'ar');

      expect(find.text('العلامات التجارية'), findsOneWidget);
      expect(find.text('بريمير كير للمستحضرات الصيدلانية'), findsOneWidget);
      // No Arabic name on the third brand, so the Latin one stands in rather than a blank —
      // and it is isolated, so it is shaped left-to-right while the column stays ragged-right.
      expect(find.text('Unbranded'), findsOneWidget);

      // The rule's own sentence is Arabic; the identifier it matches on is not, and keeps its
      // direction. Without the isolate `PCP-` reads as `-PCP`, which is a different prefix.
      expect(find.textContaining('يبدأ'), findsOneWidget);
      expect(find.textContaining(isolated('PCP-')), findsOneWidget);
    });
  });
}
