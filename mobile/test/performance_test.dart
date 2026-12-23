/// How a product sells, read by the phone and drawn by it.
///
/// What is worth a test here: that nothing on this screen works out a figure. Revenue, the
/// margin, the change against the previous period and the trend all arrive decided by the
/// Business Intelligence engine, and the phone's job is to print them — so a product's
/// revenue cannot mean one thing in the browser and another here. The figures asserted
/// below are read out of the same recorded answer the web screenshots use.
///
/// Also: that a period cut short says so rather than drawing a fortnight of trade as a
/// collapse; that a rise in discounts is read as bad news and not coloured as a win; that
/// profit names how much of the period its cost covered; and that a reader whose role
/// excludes sales figures is told, rather than shown a page of blanks.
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
import 'package:premier_dashboard/ui/widgets/performance.dart';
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

/// The recorded product answer, optionally with the sales figures taken away — which is
/// how the test asks what a reader whose role excludes them is shown.
class _ProductClient extends http.BaseClient {
  _ProductClient({this.forbidden = false, this.unitBasis, this.figures = const {}});

  final bool forbidden;

  /// Replaces the delivered-quantity figure's `meta` with a unit-of-measure verdict, so the
  /// handset's unit note can be read for a case the recorded fixture does not contain. The
  /// decision itself is the server's — `UnitBasis` — and five cases of it are held in
  /// `QueryEngineTest`; what is tested here is that the phone prints the verdict it was sent.
  final Map<String, dynamic>? unitBasis;

  /// Figures of the period that take the place of the recorded ones, for a state the fixture does
  /// not hold.
  final Map<String, dynamic> figures;
  final List<Uri> asked = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      _ when path.startsWith('/products/') => 'product',
      '/products' => 'products',
      _ => null,
    };

    var body = name == null || !File('../tools/screens/fixtures/$name.json').existsSync()
        ? {'data': <dynamic>[], 'meta': <String, dynamic>{}}
        : _fixture(name);

    if (name == 'product' && (unitBasis != null || figures.isNotEmpty)) {
      final data = (body['data'] as Map).cast<String, dynamic>();
      final performance = (data['performance'] as Map).cast<String, dynamic>();
      final period = (performance['period'] as Map).cast<String, dynamic>();
      final delivered = (period['qty_delivered'] as Map).cast<String, dynamic>();

      body = {
        ...body,
        'data': {
          ...data,
          'performance': {
            ...performance,
            'period': {
              ...period,
              if (unitBasis != null) 'qty_delivered': {...delivered, 'meta': unitBasis},
              ...figures,
            },
          },
        },
      };
    }

    if (name == 'product' && forbidden) {
      final data = (body['data'] as Map).cast<String, dynamic>();
      body = {
        ...body,
        'data': {
          ...data,
          'performance': const {'state': 'unavailable', 'reason': 'not_permitted'},
        },
      };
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

void main() {
  final recorded = Performance.from(
    (_fixture('product')['data'] as Map).cast<String, dynamic>()['performance'],
  );

  group('Performance', () {
    test('arrives whole: the period, the comparison, the trend and who bought it', () {
      expect(recorded.isAvailable, isTrue);
      expect(recorded.comparable, isTrue);

      // Figures stay strings, digit for digit, from the server to the screen.
      expect(recorded.figure('revenue').raw, '85536.063');
      expect(recorded.figure('revenue').currency, 'KWD');
      expect(recorded.figure('qty_delivered').count, 512);
      expect(recorded.figure('order_count').count, 24);
      expect(recorded.figure('customer_count').count, 21);
      expect(recorded.figure('margin_percent').raw, '36.23');

      expect(recorded.trend, hasLength(13));
      expect(recorded.customers, hasLength(5));
      expect(recorded.customerTotal, 21);
      expect(recorded.warehouses, hasLength(2));
    });

    test('a movement carries its own direction, not a sign to be guessed at', () {
      final revenue = recorded.movement('revenue');

      expect(revenue, isNotNull);
      expect(revenue!.direction, 'down');
      expect(revenue.percent.raw, '-19.07');

      // Discounts rose, which is a fall in the owner's favour and must not read as a win.
      expect(recorded.movement('discount_amount')?.direction, 'up');
      expect(recorded.note('discount_amount')?.higherIsBetter, isFalse);
      expect(recorded.note('revenue')?.higherIsBetter, isTrue);
    });

    test('names the buckets the period cuts short, and dashes the last of them', () {
      // The window runs 15 Dec 2025 to 14 Dec 2026, so the first month and the last are
      // both short; only the last is the end of the line, so only that tail is dashed.
      expect(recorded.partialBuckets, [0, 12]);
      expect(recorded.partialFrom, 12);
      expect(recorded.trendGrain, 'month');
    });

    test('profit says how much of the period its cost covered', () {
      final profit = recorded.figure('gross_profit');

      expect(profit.meta['lines_with_cost'], 24);
      expect(profit.meta['lines_without_cost'], 0);
    });

    test('a page the reader may not see is a refusal, not a page of blanks', () {
      final refused = Performance.from(const {'state': 'unavailable', 'reason': 'not_permitted'});

      expect(refused.isAvailable, isFalse);
      expect(refused.isForbidden, isTrue);
      expect(refused.figure('revenue').isAvailable, isFalse);
    });
  });

  group('The product screen', () {
    late _ProductClient client;
    late AuthController auth;
    late FiltersController filters;

    Future<void> start({
      bool forbidden = false,
      Map<String, dynamic>? unitBasis,
      Map<String, dynamic> figures = const {},
    }) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'en',
      });

      client = _ProductClient(forbidden: forbidden, unitBasis: unitBasis, figures: figures);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, {String locale = 'en'}) async {
      tester.view.physicalSize = const Size(900, 5200);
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
          home: RecordDetailScreen.product(
            auth: auth,
            id: 5964,
            title: 'NordMed Multivitamin 500ml',
            filters: filters,
          ),
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('opens on how the product sells, not on its SKU', (tester) async {
      await start();
      await open(tester);

      expect(find.text('Revenue'), findsOneWidget);
      expect(find.textContaining('85,536.063'), findsOneWidget);
      expect(find.text('What it earns'), findsOneWidget);
      expect(find.text('36.23%'), findsOneWidget);
      // The catalogue is kept, at the foot, rather than being the first thing shown.
      expect(find.text('Catalogue'), findsOneWidget);
    });

    testWidgets('prints the comparison with the years its dates belong to', (tester) async {
      await start();
      await open(tester);

      // "15 Dec – 14 Dec" names nothing: the two dates are a year apart.
      expect(find.textContaining('15 Dec 2024'), findsOneWidget);
      expect(find.textContaining('14 Dec 2025'), findsOneWidget);
    });

    testWidgets('says which months the period does not cover in full', (tester) async {
      await start();
      await open(tester);

      expect(find.textContaining('does not cover December 2025 and December 2026'), findsOneWidget);
    });

    testWidgets('says how much of the period the profit figure covers', (tester) async {
      await start();
      await open(tester);

      expect(find.textContaining('Cost is recorded on every order line'), findsOneWidget);
      expect(find.text('Nothing was returned in this period.'), findsOneWidget);
    });

    const worth = {'state': 'ok', 'value': '410.500', 'currency': 'KWD', 'decimals': 3};

    testWidgets('a returned quantity that is withheld is never said to be nought', (tester) async {
      await start(
        figures: const {
          'returned_qty': {
            'state': 'unavailable',
            'reason': 'lines_not_classified',
            'detail': 'Odoo has not said which of these lines are a sale and which its cost.',
          },
          'returned_value': worth,
        },
      );
      await open(tester);

      expect(find.textContaining('0 returned'), findsNothing);
      expect(find.textContaining('Returned goods are worth'), findsOneWidget);
      expect(find.textContaining('Odoo has not said which of these lines'), findsOneWidget);
    });

    testWidgets('a returned quantity keeps its fraction and says that it is an estimate', (
      tester,
    ) async {
      await start(
        figures: const {
          'returned_qty': {
            'state': 'estimated',
            'value': '2.500000',
            'basis': 'Odoo has not said of 1 of the 4 invoice lines whether it is a cost.',
            'meta': {
              'units': ['kg'],
            },
          },
          'returned_value': worth,
        },
      );
      await open(tester);

      expect(find.textContaining('2.5 kg'), findsOneWidget);
      expect(find.textContaining('(Estimate) returned, worth'), findsOneWidget);
      expect(find.textContaining('whether it is a cost'), findsOneWidget);
    });

    testWidgets('names the buyers and how many units each took', (tester) async {
      await start();
      await open(tester);

      expect(find.text('Who buys it'), findsOneWidget);
      expect(find.textContaining('21 customers in all'), findsOneWidget);
      // Contains, not equals: a name is wrapped in a first-strong isolate so an Arabic one
      // keeps its own shaping without dragging the row's alignment with it.
      expect(find.textContaining('Orion Clinics Group'), findsOneWidget);
      expect(find.text('68 units sold'), findsOneWidget);
    });

    testWidgets('a quantity converted from several units says so and names them', (tester) async {
      await start(
        unitBasis: const {
          'units': ['Units'],
          'converted_from': ['Dozens', 'Units'],
          'converted_to': 'Units',
        },
      );
      await open(tester);

      expect(
        find.textContaining('Converted to Units from Dozens، Units'),
        findsOneWidget,
        reason: 'a converted total must not read as one that needed no conversion',
      );
    });

    testWidgets('a quantity the server could only partly place names the units it mixed', (
      tester,
    ) async {
      await start(
        unitBasis: const {
          'units': ['Dozens', 'Units'],
          'mixed_units': true,
          'lines_without_unit': 3,
        },
      );
      await open(tester);

      expect(find.textContaining('more than one unit of measure'), findsOneWidget);
    });

    testWidgets('a reader whose role excludes sales figures is told so', (tester) async {
      await start(forbidden: true);
      await open(tester);

      expect(find.textContaining('does not include sales figures'), findsOneWidget);
      expect(find.text('What it earns'), findsNothing);
      // The catalogue entry is still theirs to read.
      expect(find.text('Catalogue'), findsOneWidget);
    });

    testWidgets('Arabic reads the same answer in its own words', (tester) async {
      await start();
      await open(tester, locale: 'ar');

      expect(find.text('ما يحققه'), findsOneWidget);
      expect(find.text('من يشتريه'), findsOneWidget);
      expect(find.textContaining('لا تغطي ديسمبر 2025 وديسمبر 2026'), findsOneWidget);
      // The figures themselves are written the same way in both languages.
      expect(find.textContaining('85,536.063'), findsOneWidget);
    });
  });
}
