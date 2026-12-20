/// What one invoice line says on a handset.
///
/// The owner asked each line to carry ten things, and added the condition that decides the shape
/// of all of them: *if a field is unavailable, present an honest unavailable state rather than
/// inventing a value.* Three of the ten are not stored anywhere and are derived from figures Odoo
/// recorded — the unit, the price after the discount, and the tax — and each has a state in which
/// it cannot be derived at all.
///
/// Two of those states would both print as a dash and must not mean the same thing. A line Odoo
/// charged no tax on is a decision somebody made; a line whose taxes this mirror never read is a
/// gap in our own history. Folding the second into the first turns our ignorance into a statement
/// about the owner's business.
///
/// This is the handset half of `backend/tests/Feature/Api/InvoiceLineDetailTest.php`, and it
/// reads the same screenshot fixture the web screens are photographed against, so a payload that
/// drifts from the server fails here rather than being noticed in a picture.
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

class _InvoiceClient extends http.BaseClient {
  _InvoiceClient({this.items});

  /// Lines to serve in place of the fixture's own, for a case the fixture does not hold.
  final List<Map<String, dynamic>>? items;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    Map<String, dynamic> invoice() {
      final body = _fixture('invoice');
      final data = (body['data'] as Map).cast<String, dynamic>();

      return {
        'data': {...data, if (items != null) 'items': items},
      };
    }

    final body = switch (path) {
      '/auth/me' => _fixture('me'),
      '/companies' => _fixture('companies'),
      _ when path.startsWith('/invoices/') => invoice(),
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
  Future<void> open(
    WidgetTester tester, {
    String locale = 'en',
    List<Map<String, dynamic>>? items,
  }) async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': locale,
    });

    final auth = AuthController(store: _FakeStore(), httpClient: _InvoiceClient(items: items));
    await auth.bootstrap(biometricRequired: false);

    tester.view.physicalSize = const Size(900, 4000);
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
        home: RecordDetailScreen.invoice(auth: auth, id: 59869, title: 'INV/2026/01165'),
      ),
    );

    for (var i = 0; i < 12; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }
  }

  /// Every `Text` on the screen, flattened, so a case can ask what a line actually says.
  List<String> drawn(WidgetTester tester) => tester
      .widgetList<Text>(find.byType(Text))
      .map((text) => text.data ?? '')
      .where((text) => text.isNotEmpty)
      .toList();

  group('An invoice line on a handset', () {
    testWidgets('names the reference that identifies the goods', (tester) async {
      await open(tester);

      expect(find.text('NM-ELEC-250'), findsOneWidget);
      expect(find.text('NM-MVIT-60'), findsOneWidget);
    });

    testWidgets('names the unit its quantity is counted in', (tester) async {
      await open(tester);

      expect(find.text('Boxes of 6'), findsOneWidget);
    });

    testWidgets('says a unit is unrecorded rather than leaving the quantity bare', (tester) async {
      await open(tester);

      // The line whose product names no unit either. A dash is a statement; silence would read
      // as pieces, and twenty-three pieces is not twenty-three of whatever this is.
      expect(find.text('—'), findsWidgets);
      expect(
        tester.widget<Semantics>(
          find.ancestor(of: find.text('—'), matching: find.byType(Semantics)).first,
        ).properties.label,
        'No unit recorded',
      );
    });

    testWidgets('explains a discounted line with the price before the discount', (tester) async {
      await open(tester);

      final text = drawn(tester);

      // 448.450 less 20% is the 358.760 the line is priced at, and both numbers are needed for
      // the subtotal to make sense.
      expect(text.any((t) => t.contains('Unit price 448.45') && t.contains('Discount 20%')), isTrue,
          reason: 'the discounted line should state what one unit cost before the discount');

      // And the price it is charged at is the one after the discount, which is what the subtotal
      // divides by: 36 × 358.76 is 12,915.36.
      expect(text.any((t) => t.contains('358.760')), isTrue);
    });

    testWidgets('does not write a discount row on a line that has none', (tester) async {
      await open(tester);

      final text = drawn(tester);

      expect(text.any((t) => t.contains('Discount 0')), isFalse,
          reason: 'a column of zeroes on a phone is noise, and the price above is already net');
    });

    testWidgets('states the tax beside the net it was charged on', (tester) async {
      await open(tester);

      final text = drawn(tester);

      expect(text.any((t) => t.contains('Subtotal 12,915.36') && t.contains('Tax 645.768')), isTrue);
    });

    /// The distinction the whole correction turns on, in the two directions it has.
    testWidgets('says so where the taxes on a line were never read', (tester) async {
      await open(tester);

      // The fixture's first line carries `taxes: null` — never read — and says so in words.
      expect(drawn(tester).any((t) => t.contains('Not read by this mirror')), isTrue);
    });

    testWidgets('says nothing of the sort where Odoo charged no tax', (tester) async {
      await open(tester, items: [
        {
          ...(_fixture('invoice')['data'] as Map)['items'][0] as Map<String, dynamic>,
          // `[]` is a decision Odoo recorded, and a decision needs no apology.
          'taxes': <dynamic>[],
          'tax': '0.000000',
        },
      ]);

      expect(drawn(tester).any((t) => t.contains('Not read by this mirror')), isFalse);
    });

    testWidgets('draws a withheld tax as a dash and never as a zero', (tester) async {
      await open(tester, items: [
        {
          ...(_fixture('invoice')['data'] as Map)['items'][0] as Map<String, dynamic>,
          'tax': null,
          'tax_unavailable_reason': 'line_total_is_below_its_subtotal',
          'taxes': <dynamic>[],
        },
      ]);

      final text = drawn(tester);

      expect(text.any((t) => t.contains('Tax —')), isTrue);
      expect(text.any((t) => t.contains('Tax 0')), isFalse,
          reason: 'a figure that could not be derived must not be published as nothing charged');
    });

    testWidgets('says all of it in Arabic too', (tester) async {
      await open(tester, locale: 'ar');

      final text = drawn(tester);

      expect(find.text('NM-ELEC-250'), findsOneWidget, reason: 'a product code is not translated');
      expect(text.any((t) => t.contains('الخصم')), isTrue);
      expect(text.any((t) => t.contains('الضريبة')), isTrue);
      expect(text.any((t) => t.contains('لم تقرأها هذه النسخة')), isTrue);
    });
  });
}
