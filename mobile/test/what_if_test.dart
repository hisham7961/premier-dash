/// What if, as the phone runs it — V3 §36.
///
/// Four refusals, and a test for each: nothing in the scenario column is recorded, a price
/// assumption may not travel without a volume one, a lever the engine cannot move is named
/// rather than offered, and the cash effect carries no dates and says where dated cash lives.
library;

import 'dart:convert';
import 'dart:io';
import 'dart:ui' show SemanticsAction;

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/what_if.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/what_if_screen.dart';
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

class _WhatIfClient extends http.BaseClient {
  final List<Uri> asked = [];
  final List<Map<String, dynamic>> posted = [];

  /// What the levers are answered with instead of being named.
  int? leversRefused;

  /// What a scenario is answered with instead of being worked out.
  int? runRefused;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');

    if (request.method == 'POST' && path == '/analytics/what-if' && runRefused != null) {
      return _reply(request, {'error': 'server_error', 'message': 'It did not work.'}, runRefused!);
    }
    if (request.method == 'POST' && path == '/analytics/what-if') {
      posted.add(jsonDecode((request as http.Request).body) as Map<String, dynamic>);
      return _reply(request, _fixture('what-if'));
    }

    if (path == '/analytics/what-if/levers') {
      if (leversRefused case final status?) {
        return _reply(request, {'error': 'refused', 'message': 'No.'}, status);
      }
    }

    final body = switch (path) {
      '/analytics/what-if/levers' => _fixture('what-if-levers'),
      '/auth/me' => _fixture('me'),
      '/companies' => _fixture('companies'),
      _ => {'data': <dynamic>[], 'meta': <String, dynamic>{}},
    };

    return _reply(request, body);
  }

  http.StreamedResponse _reply(
    http.BaseRequest request,
    Map<String, dynamic> body, [
    int status = 200,
  ]) => http.StreamedResponse(
    Stream.value(utf8.encode(jsonEncode(body))),
    status,
    headers: {'content-type': 'application/json', contractHeader.toLowerCase(): '${Env.contract}'},
    request: request,
  );
}

void main() {
  group('the levers', () {
    test('separates what the engine can move from what it cannot', () {
      final catalogue = LeverCatalogue.from(_fixture('what-if-levers'));

      expect(catalogue.modelled.map((l) => l.id), [
        'selling_price',
        'discount',
        'sales_volume',
        'purchase_cost',
        'operating_expenses',
      ]);
      expect(catalogue.notModelled.map((l) => l.id), contains('exchange_rate'));
      expect(catalogue.notModelled.map((l) => l.id), contains('tax'));
    });

    test('an unmodelled lever carries the reason, in both languages', () {
      final catalogue = LeverCatalogue.from(_fixture('what-if-levers'));

      for (final lever in catalogue.notModelled) {
        expect(lever.reasonText(false), isNotEmpty, reason: '${lever.id} has no English reason');
        expect(lever.reasonText(true), isNotEmpty, reason: '${lever.id} has no Arabic reason');
      }

      expect(
        catalogue.lever('exchange_rate')!.reasonText(false),
        contains('would move money that never left this currency'),
      );
    });

    test('a price assumption is not allowed to travel alone', () {
      final catalogue = LeverCatalogue.from(_fixture('what-if-levers'));

      expect(catalogue.requiresVolume, containsAll(['selling_price', 'discount']));
      expect(catalogue.needsVolume(['selling_price']), isTrue);
      expect(catalogue.needsVolume(['discount']), isTrue);
      // Said, and therefore allowed: nought is a valid answer, and saying it is different from
      // not being asked.
      expect(catalogue.needsVolume(['selling_price', 'sales_volume']), isFalse);
      expect(catalogue.needsVolume(['purchase_cost']), isFalse);
      expect(catalogue.volumeReason(false), contains('is itself an assumption'));
      expect(catalogue.volumeReason(true), isNotEmpty);
    });
  });

  group('the answer', () {
    test('every supposed figure is an estimate and every measured one is not', () {
      final result = WhatIfResult.from(_fixture('what-if'));

      for (final line in result.baseline.entries) {
        expect(
          line.value.isEstimate,
          isFalse,
          reason: '${line.key} baseline claims to be an estimate',
        );
      }
      for (final line in result.scenario.entries) {
        expect(line.value.isEstimate, isTrue, reason: '${line.key} scenario is not badged');
        expect(line.value.basisIn(false), contains('Not an accounting figure'));
        expect(line.value.basisIn(true), isNotEmpty);
      }

      expect(result.baseline['revenue']?.raw, '3740108.424');
      expect(result.scenario['revenue']?.raw, '3848571.568');
      expect(result.changes['revenue']?.raw, '108463.144');
      expect(result.changePercents['revenue']?.raw, '2.90');
      expect(result.currency, 'KWD');
    });

    test('keeps "this is simulated" apart from "this is what the chain cannot do"', () {
      final result = WhatIfResult.from(_fixture('what-if'));

      expect(result.simulatedNotice, isNotNull);
      expect(result.simulatedNotice!.text(false), contains('supposed, not recorded'));
      expect(result.simulatedNotice!.text(true), isNotEmpty);

      // The limits are a different statement, and are listed under their own heading.
      final codes = result.limits.map((w) => w.code);
      expect(codes, contains('operating_expenses_are_moved_as_one_block'));
      expect(codes, contains('volume_assumes_the_same_mix'));
      expect(codes, isNot(contains('these_figures_are_simulated')));
      for (final limit in result.limits) {
        expect(limit.text(false), isNotEmpty);
        expect(limit.text(true), isNotEmpty);
      }
    });

    test('the cash effect is undated and says where dated cash lives', () {
      final result = WhatIfResult.from(_fixture('what-if'));
      final cash = result.cash!;

      expect(cash.isDated, isFalse);
      expect(cash.change?.isEstimate, isTrue);
      expect(cash.whyText(false), contains('use the cash flow forecast'));
      expect(cash.whyText(true), isNotEmpty);
      // Undated, and the figure's own basis says it is the change in net profit.
      expect(cash.change?.basisIn(false), contains('It is the change in net profit'));
    });

    test('break-even states the arithmetic it assumes', () {
      final result = WhatIfResult.from(_fixture('what-if'));
      final breakEven = result.breakEven!;

      expect(breakEven.revenue?.raw, '143019.027');
      expect(breakEven.distance?.raw, '3705552.541');
      expect(
        breakEven.assumesText(false),
        contains('cost of sales moves with revenue and operating expenses'),
      );
      expect(breakEven.assumesText(true), isNotEmpty);
    });

    test('a sensitivity curve marks the assumption among its steps', () {
      final result = WhatIfResult.from(_fixture('what-if'));
      final curve = result.sensitivity.first;

      expect(curve.lever, 'selling_price');
      expect(curve.points.length, greaterThan(2));
      expect(curve.stepPoints, '5.00');

      final chosen = curve.points.where((p) => p.isTheAssumption).toList();
      expect(chosen, hasLength(1));
      expect(chosen.single.changePercent, '5');
      // Every point on the curve is supposed, including the ends.
      expect(curve.points.every((p) => p.netProfit.isEstimate), isTrue);
    });

    test('echoes the assumptions it was given, volume included', () {
      final result = WhatIfResult.from(_fixture('what-if'));

      expect(result.assumptions.map((a) => a.lever), [
        'selling_price',
        'sales_volume',
        'purchase_cost',
      ]);
      expect(result.assumptions.first.changePercent, '5');
      expect(result.assumptions.first.labelText(true), 'سعر البيع');
      expect(result.assumptions[1].changePercent, '-2');
    });
  });

  group('the screen', () {
    late AuthController auth;
    late FiltersController filters;
    late _WhatIfClient client;

    Future<void> start() async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _WhatIfClient();
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, {String locale = 'en'}) async {
      tester.view.physicalSize = const Size(900, 7000);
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
          home: WhatIfScreen(auth: auth, filters: filters),
        ),
      );

      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('names the levers it will not pretend to move', (tester) async {
      await start();
      await open(tester);

      expect(find.text('What if'), findsOneWidget);
      expect(find.text('Levers this engine does not model'), findsOneWidget);
      // Named while folded, and each with its reason once opened.
      expect(find.textContaining('Exchange rates, '), findsOneWidget);
      await tester.tap(find.text('Levers this engine does not model'));
      await tester.pumpAndSettle();
      expect(find.text('Exchange rates'), findsOneWidget);
      expect(find.textContaining('would move money that never left this currency'), findsOneWidget);
    });

    testWidgets('adds the volume assumption §36 insists on, and says it did', (tester) async {
      await start();
      await open(tester);

      expect(find.textContaining('Added for you'), findsNothing);
      await tester.tap(find.widgetWithText(FilterChip, 'Selling price'));
      await tester.pumpAndSettle();

      expect(find.textContaining('Added for you'), findsOneWidget);
      expect(find.textContaining('is itself an assumption'), findsOneWidget);
      // Both are in the scenario: the one chosen and the one added.
      for (final lever in ['Selling price', 'Sales volume']) {
        expect(
          tester.widget<FilterChip>(find.widgetWithText(FilterChip, lever)).selected,
          isTrue,
          reason: lever,
        );
      }
      expect(client.posted, isEmpty);
    });

    testWidgets('sends both assumptions and shows measured beside supposed', (tester) async {
      await start();
      await open(tester);

      await tester.tap(find.widgetWithText(FilterChip, 'Selling price'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Run the scenario'));
      await tester.pumpAndSettle();

      expect(client.posted, hasLength(1));
      final sent = (client.posted.single['assumptions'] as List).cast<Map<String, dynamic>>();
      expect(sent.map((a) => a['lever']), containsAll(['selling_price', 'sales_volume']));
      // Nought is what was said, and it was said rather than assumed.
      expect(sent.firstWhere((a) => a['lever'] == 'sales_volume')['change_percent'], '0');

      expect(sent.firstWhere((a) => a['lever'] == 'selling_price')['change_percent'], '0');

      expect(find.text('Every line'), findsOneWidget);
      expect(find.text('Baseline'), findsWidgets);
      expect(find.text('Scenario'), findsOneWidget);
      await tester.tap(find.text('What this chain cannot tell apart'));
      await tester.pumpAndSettle();
      expect(find.textContaining('supposed, not recorded'), findsOneWidget);
    });

    testWidgets('moving a lever asks nothing, and each of its nine places can be asked about', (
      tester,
    ) async {
      final semantics = tester.ensureSemantics();
      await start();
      await open(tester);
      final run = find.widgetWithText(TextButton, 'Run the scenario');
      expect(tester.widget<TextButton>(run).onPressed, isNull, reason: 'nothing is assumed yet');

      Future<void> press(Finder what) async {
        await tester.tap(what);
        await tester.pumpAndSettle();
      }

      for (var i = 0; i < 4; i++) {
        await press(find.byTooltip('Purchase cost: one step less'));
      }
      expect(client.posted, isEmpty, reason: 'a lever on its way is no question');

      for (final percent in ['-20', '-10', '-5', '-2', '0', '2', '5', '10', '20']) {
        await press(run);
        expect(client.posted.last['assumptions'], [
          {'lever': 'purchase_cost', 'change_percent': percent},
        ]);
        if (percent != '20') await press(find.byTooltip('Purchase cost: one step more'));
      }
      expect(client.posted, hasLength(9));

      // The same is asked again as often as it is wanted.
      expect(find.text('Every line'), findsOneWidget);
      await press(run);
      expect(client.posted, hasLength(10));
      expect(client.posted.last, client.posted[8]);

      // A lever that is moved takes the answer with it, by somebody who hears the page as well.
      final slider = find.semantics.byValue(RegExp('^Purchase cost'));
      tester.semantics.performAction(slider, SemanticsAction.decrease);
      await tester.pumpAndSettle();
      expect(find.text('Every line'), findsNothing);
      expect(client.posted, hasLength(10));

      // Taken out, it is not assumed at nought: there is nothing left to ask.
      await press(find.widgetWithText(FilterChip, 'Purchase cost'));
      expect(tester.widget<TextButton>(run).onPressed, isNull);
      semantics.dispose();
    });

    testWidgets('levers that do not come say why, and ask again only where that can help', (
      tester,
    ) async {
      await start();
      client.leversRefused = 500;
      await open(tester);

      expect(find.textContaining('ApiException'), findsNothing);
      expect(find.text('Something went wrong'), findsOneWidget);

      client.leversRefused = 403;
      await tester.tap(find.text('Try again'));
      await tester.pumpAndSettle();

      expect(find.text('Not permitted'), findsOneWidget);
      expect(find.text('Try again'), findsNothing);
    });

    testWidgets('a scenario that could not be run says why beside the press that runs it again', (
      tester,
    ) async {
      await start();
      client.runRefused = 500;
      await open(tester);

      final lever = find.byTooltip('Purchase cost: one step less');
      await tester.ensureVisible(lever);
      await tester.tap(lever);
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(TextButton, 'Run the scenario'));
      await tester.pumpAndSettle();

      expect(find.text('It did not work.'), findsOneWidget);
      expect(client.posted, isEmpty);

      client.runRefused = null;
      await tester.tap(find.text('Try again'));
      await tester.pumpAndSettle();

      expect(find.text('It did not work.'), findsNothing);
      expect(client.posted, hasLength(1));
    });

    testWidgets('the cash card refuses to look dated', (tester) async {
      await start();
      await open(tester);

      await tester.tap(find.widgetWithText(FilterChip, 'Purchase cost'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Run the scenario'));
      await tester.pumpAndSettle();

      expect(find.text('Effect on cash'), findsOneWidget);
      expect(find.text('Undated'), findsOneWidget);
      expect(find.text('Dated'), findsNothing);
      expect(find.textContaining('use the cash flow forecast'), findsOneWidget);
      // And the limits of the arithmetic, under their own heading.
      expect(find.text('What this chain cannot tell apart'), findsOneWidget);
    });

    testWidgets('Arabic names the same things in Arabic', (tester) async {
      await start();
      await open(tester, locale: 'ar');

      expect(find.text('ماذا لو'), findsOneWidget);
      expect(find.text('العوامل'), findsOneWidget);
      expect(find.text('عوامل لا يحاكيها هذا المحرّك'), findsOneWidget);
      expect(find.textContaining('أسعار الصرف، '), findsOneWidget);
    });
  });
}
