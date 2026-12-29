/// Where a customer stands, and how they settle — read by the phone and drawn by it.
///
/// What is worth a test here: that nothing on this screen computes a segment. The scores,
/// the bands and the rule that fired all arrive decided, and the only thing the phone may do
/// is print them, so a boundary cannot mean one thing in the browser and another here. The
/// cross-check below proves it the hard way: every scored customer in the recorded answer is
/// measured against the rule table the same answer published, and a label that does not
/// satisfy its own rule fails the test.
///
/// Also: that figures stay strings, so 4,351,875.127 KWD keeps its fils; that a band reads
/// as a sentence rather than as two numbers with a dash; that a delay is a direction, a word
/// and a figure and never a colour alone; and that the settlement caveat reaches the screen
/// in the reader's language, because the one thing this must never become is a credit score.
library;

import 'dart:convert';
import 'dart:io';

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:premier_dashboard/ui/kit/kit.dart' show ScopePick, Signs;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/api_client.dart' show contractHeader;
import 'package:premier_dashboard/core/env.dart';
import 'package:premier_dashboard/core/formats.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/segmentation.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/analytics_screens.dart';
import 'package:premier_dashboard/ui/screens/customers_screen.dart';
import 'package:premier_dashboard/ui/widgets/standing.dart';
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

/// Answers from the recordings the web screenshot tool made, so both clients are judged on
/// the same figures. `withoutReceivables` takes one permission away, which is how the test
/// asks what a reader who may not see receivables is shown.
class _StandingClient extends http.BaseClient {
  _StandingClient({this.withoutReceivables = false});

  final bool withoutReceivables;
  final List<Uri> asked = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/finance' => 'finance',
      '/customers' => 'customers',
      '/customers/segments' => 'customer-segments',
      '/customers/payment-behaviour' => 'payment-behaviour',
      _ when path.startsWith('/customers/') => 'customer',
      _ => null,
    };

    var body = name == null || !File('../tools/screens/fixtures/$name.json').existsSync()
        ? {'data': <dynamic>[], 'meta': <String, dynamic>{}}
        : _fixture(name);

    if (name == 'me' && withoutReceivables) {
      final user = (body['user'] as Map).cast<String, dynamic>();
      body = {
        ...body,
        'user': {
          ...user,
          'is_owner': false,
          'permissions': (user['permissions'] as List)
              .where((permission) => permission != 'finance.view_receivables')
              .toList(),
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
  group('Segmentation', () {
    final segmentation = Segmentation.from(_fixture('customer-segments'));

    test('arrives whole: window, thresholds, every segment and every rule', () {
      expect(segmentation.isAvailable, isTrue);
      expect(segmentation.windowStart, '2025-12-15');
      expect(segmentation.windowEnd, '2026-12-14');
      expect(segmentation.windowDays, 365);

      // Ten rules, and a row for each of them — an empty "Champions" is information.
      expect(segmentation.rules, hasLength(10));
      expect(segmentation.segments, hasLength(10));
      expect(
        segmentation.segments.map((row) => row.id),
        orderedEquals(segmentation.rules.map((rule) => rule.id)),
      );

      expect(segmentation.thresholds.windowDays, 365);
      expect(segmentation.thresholds.recencyDays, [30, 60, 120, 240]);
      expect(segmentation.thresholds.frequencyOrders, [1, 2, 4, 8]);
      expect(segmentation.thresholds.monetaryAmounts, ['1000', '5000', '20000', '50000']);
      expect(segmentation.thresholds.currency, 'KWD');
      expect(segmentation.thresholdsAreDefault, isTrue);
    });

    test('says how many it looked at and who it could not score', () {
      final coverage = segmentation.coverage;

      expect(coverage.withOrders, 98);
      expect(coverage.scored, 98);
      expect(coverage.shown, segmentation.customers.length);
      expect(coverage.noConvertibleRevenue, 0);
      expect(coverage.noContactRecord, 0);
      expect(coverage.currency, 'KWD');
    });

    test('keeps every figure a string, digit for digit', () {
      final champions = segmentation.segments.first;

      expect(champions.id, 'champions');
      expect(champions.revenue, '4351875.127');
      // Parsing to a double on the way in would cost the fils the ledger was careful about.
      expect(champions.revenue, isA<String>());
      expect(segmentation.customers.first.revenue, isA<String>());
      expect(segmentation.customers.first.evidence.revenue, isA<String>());
    });

    test('every scored customer satisfies the rule its own label names', () {
      // Read from the raw answer rather than from the model: the phone only ever prints the
      // rendered condition, so the numeric ranges are the server's own published claim and
      // this test holds the server's labels against it.
      final declared = {
        for (final rule in (_fixture('customer-segments')['data']['rules'] as List))
          rule['id'] as String: (
            recency: (rule['recency'] as List).cast<int>(),
            frequency: (rule['frequency'] as List).cast<int>(),
            monetary: (rule['monetary'] as List).cast<int>(),
          ),
      };

      expect(segmentation.customers, isNotEmpty);

      for (final customer in segmentation.customers) {
        final rule = declared[customer.segment];
        expect(rule, isNotNull, reason: '${customer.name} is in an unpublished segment');

        expect(
          customer.recency,
          inInclusiveRange(rule!.recency.first, rule.recency.last),
          reason: '${customer.name}: ${customer.segment} does not allow R${customer.recency}',
        );
        expect(
          customer.frequency,
          inInclusiveRange(rule.frequency.first, rule.frequency.last),
          reason: '${customer.name}: ${customer.segment} does not allow F${customer.frequency}',
        );
        expect(
          customer.monetary,
          inInclusiveRange(rule.monetary.first, rule.monetary.last),
          reason: '${customer.name}: ${customer.segment} does not allow M${customer.monetary}',
        );
      }
    });

    test('each score comes with the band the measurement fell into', () {
      final customer = segmentation.customers.firstWhere((row) => row.id == '1:1004');

      expect(customer.segment, 'loyal');
      expect(customer.rule, 'R 3–5 and F 3–5');
      expect(customer.ruleText(true), startsWith('حداثة'));
      expect((customer.recency, customer.frequency, customer.monetary), (3, 5, 5));

      // Days can name their own first value; an amount cannot, so it is "above".
      expect(customer.evidence.recencyBand.from, '61');
      expect(customer.evidence.recencyBand.to, '120');
      expect(customer.evidence.recencyBand.fromExclusive, isFalse);
      expect(customer.evidence.daysSinceOrder, inInclusiveRange(61, 120));

      expect(customer.evidence.frequencyBand.from, '8');
      expect(customer.evidence.frequencyBand.to, isNull);
      expect(customer.evidence.frequencyBand.fromExclusive, isTrue);
      expect(customer.evidence.orders, greaterThan(8));
    });

    test('the bands rebuilt from the cut points match the ones the server sent', () {
      final thresholds = segmentation.thresholds;
      final customer = segmentation.customers.firstWhere((row) => row.id == '1:1004');

      final recency = thresholds.band(
        thresholds.recencyCuts,
        customer.recency,
        descending: true,
        unit: 'days',
      );
      expect((recency.from, recency.to, recency.fromExclusive), ('61', '120', false));

      final frequency = thresholds.band(
        thresholds.frequencyCuts,
        customer.frequency,
        descending: false,
        unit: 'orders',
      );
      expect((frequency.from, frequency.to, frequency.fromExclusive), ('8', null, true));

      // Score 1 on an ascending scale has no lower bound to print.
      final lowest = thresholds.band(thresholds.monetaryAmounts, 1, descending: false, unit: 'KWD');
      expect((lowest.from, lowest.to), (null, '1000'));
    });

    test('groups by segment without losing anybody', () {
      final counted = <String, int>{};
      for (final customer in segmentation.customers) {
        counted[customer.segment] = (counted[customer.segment] ?? 0) + 1;
      }

      for (final row in segmentation.segments) {
        expect(
          segmentation.inSegment(row.id),
          hasLength(counted[row.id] ?? 0),
          reason: 'the ${row.id} drilldown disagrees with its own row',
        );
      }

      expect(counted.values.fold(0, (a, b) => a + b), segmentation.customers.length);
    });
  });

  group('Payment behaviour', () {
    test('reads one customer’s settlement history and what it could not measure', () {
      final behaviour = PaymentBehaviour.from(
        (_fixture('customer')['data']['payment_behaviour'] as Map).cast<String, dynamic>(),
      );

      expect(behaviour.isAvailable, isTrue);
      expect(behaviour.measured, 6);
      expect(behaviour.minimumInvoices, 3);
      expect(behaviour.sufficient, isTrue);
      expect(behaviour.averageDays, '3.5');
      expect(behaviour.medianDays, '6.0');
      expect(behaviour.bestDays, -36);
      expect(behaviour.worstDays, 38);
      expect(behaviour.onTime, 2);
      expect(behaviour.late, 4);

      // An open invoice is not a late one, and the count is reported rather than folded in.
      expect(behaviour.stillOpen, 2);
      expect(behaviour.settledWithoutPayment, 0);

      // The averages are not whole numbers, so they stay strings.
      expect(behaviour.averageDays, isA<String>());
      expect(behaviour.caveatText(false), contains('not a credit assessment'));
      expect(behaviour.caveatText(true), contains('ائتمانياً'));
    });

    test('the ranking carries the figures behind each average and who it left out', () {
      final payers = SlowPayers.from(_fixture('payment-behaviour'));

      expect(payers.isAvailable, isTrue);
      expect(payers.rows, hasLength(20));
      expect(payers.minimumInvoices, 3);
      expect(payers.excludedTooFew, 13);

      final worst = payers.rows.first;
      expect(worst.name, 'Crescent Distribution');
      expect(worst.invoices, 3);
      expect(worst.averageDays, '44.0');
      expect(worst.worstDays, 59);
      expect(worst.onTime, 0);
      expect(worst.late, 3);

      // Slowest first, every row at or above the minimum.
      for (final row in payers.rows) {
        expect(row.invoices, greaterThanOrEqualTo(payers.minimumInvoices));
      }
      expect(
        payers.rows.map((row) => double.parse(row.averageDays)).toList(),
        orderedEquals(
          payers.rows.map((row) => double.parse(row.averageDays)).toList()
            ..sort((a, b) => b.compareTo(a)),
        ),
      );
    });

    test('a reader without the permission is told, not shown a zero', () {
      final behaviour = PaymentBehaviour.from({
        'state': 'unavailable',
        'reason': 'not_permitted',
        'minimum_invoices': 3,
      });

      expect(behaviour.isAvailable, isFalse);
      expect(behaviour.reason, 'not_permitted');
      expect(behaviour.measured, 0);
    });
  });

  group('How it reads', () {
    const strings = Strings(Locale('en'));
    const arabic = Strings(Locale('ar'));
    final formats = Formats('en');

    test('a band reads as a sentence, not as two numbers and a dash', () {
      String band(String? from, String? to, bool exclusive) => bandText(
        strings,
        formats,
        ScoreBand(score: 0, from: from, to: to, unit: 'days', fromExclusive: exclusive),
      );

      // The best recency band starts at zero, so it is only an upper bound.
      expect(band('0', '30', false), 'up to 30');
      // An inclusive lower bound with no upper: 241 belongs to the band, so not "over 241".
      expect(band('241', null, false), '241 and over');
      expect(band('8', null, true), 'over 8');
      expect(band('61', '120', false), '61 to 120');
      expect(band('4', '8', true), 'over 4, up to 8');
    });

    testWidgets('a delay is a direction, a word and a figure — never a colour alone', (
      tester,
    ) async {
      final context = await themedContext(tester);
      final early = delayText(context, strings, formats, -5);
      expect(early.arrow, '▲');
      expect(early.text, '5 days early');
      expect(early.tone, isNotNull);

      final late = delayText(context, strings, formats, 6.7);
      expect(late.arrow, '▼');
      expect(late.text, '6.7 days late');
      expect(late.tone, isNot(early.tone));

      // On the day is neither, and says so in words rather than printing a nought.
      final onTime = delayText(context, strings, formats, 0);
      expect(onTime.text, 'On the due date');
      expect(onTime.tone, isNull);

      expect(delayText(context, strings, formats, null).text, '—');
      expect(delayText(context, arabic, Formats('ar'), -5).text, isNot('5 days early'));
    });
  });

  group('the screens', () {
    late AuthController auth;
    late FiltersController filters;
    late _StandingClient client;

    Future<void> start({bool withoutReceivables = false}) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'en',
      });

      client = _StandingClient(withoutReceivables: withoutReceivables);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, Widget screen, {String locale = 'en'}) async {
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
          home: screen,
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('a profile shows the segment, its rule and the evidence behind it', (tester) async {
      await start();
      await open(
        tester,
        CustomerDetailScreen(auth: auth, filters: filters, id: '1:1071', title: 'يوسف الحربي'),
      );

      expect(find.text('Where they stand'), findsOneWidget);
      expect(find.text('Champions'), findsOneWidget);
      // The rule, printed, so the label can be argued with rather than only believed.
      expect(find.text('R 4–5 and F 4–5 and M 4–5'), findsOneWidget);
      expect(find.textContaining('Score 5'), findsWidgets);
    });

    testWidgets('a profile shows how they pay, with the caveat attached', (tester) async {
      await start();
      await open(
        tester,
        CustomerDetailScreen(auth: auth, filters: filters, id: '1:1071', title: 'يوسف الحربي'),
      );

      expect(find.text('How they pay'), findsOneWidget);
      expect(find.text('▼ 3.5 days late'), findsOneWidget);
      expect(find.text('From 6 settled invoices'), findsOneWidget);
      // Listed as a gap rather than folded into the average, with a bullet in front.
      expect(find.textContaining('2 invoices still open'), findsOneWidget);
      expect(find.textContaining('not a credit assessment'), findsOneWidget);
    });

    testWidgets('the finance screen ranks who makes the owner wait', (tester) async {
      await start();
      await open(tester, FinanceScreen(auth: auth, filters: filters));

      // Over its rows. In a window this wide the parts stand beside each other, and no strip leads to them.
      expect(find.text('Slowest to settle'), findsOneWidget);
      // Contains, not equals: a name is wrapped in a first-strong isolate so an Arabic
      // one keeps its own shaping without dragging the column's alignment with it.
      expect(find.textContaining('Crescent Distribution'), findsOneWidget);
      // Two customers happen to average the same 44 days, so the figure is not unique.
      expect(find.text('▼ 44 days late'), findsWidgets);
      expect(find.textContaining('13 customers had too few'), findsOneWidget);
    });

    testWidgets('a reader without receivables is not asked for the ranking at all', (tester) async {
      await start(withoutReceivables: true);
      await open(tester, FinanceScreen(auth: auth, filters: filters));

      expect(find.text('Slowest to settle'), findsNothing);
      expect(find.text('Slowest'), findsNothing);
      expect(
        client.asked.where((url) => url.path.endsWith('payment-behaviour')),
        isEmpty,
        reason: 'the phone asked for a ranking its reader may not see',
      );
    });

    testWidgets('the segments view lists the distribution and drills into one', (tester) async {
      await start();
      await open(tester, CustomersScreen(auth: auth, filters: filters));

      // The list is what the screen opens on; the segmentation is the second view, chosen from the
      // register's own line and no longer from a bar of tabs above it.
      expect(find.text('Champions'), findsNothing);

      await _toSegments(tester);

      expect(find.text('Champions'), findsOneWidget);
      expect(find.text('Lost'), findsOneWidget);
      expect(find.textContaining('Choose a segment'), findsOneWidget);

      await tester.tap(find.text('Champions'));
      for (var i = 0; i < 8; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      expect(find.textContaining('Champions', findRichText: true), findsWidgets);
      expect(find.textContaining('Choose a segment'), findsNothing);
    });

    testWidgets('the segmentation keeps its own window, whatever the page filter says', (
      tester,
    ) async {
      await start();
      await open(tester, CustomersScreen(auth: auth, filters: filters));

      await _toSegments(tester);

      final asked = client.asked.firstWhere((url) => url.path.endsWith('/customers/segments'));

      // No date in the question: a segment describes the customer, and "who are my
      // champions" must not change meaning because somebody narrowed the screen to a week.
      expect(asked.queryParameters.containsKey('date_from'), isFalse);
      expect(asked.queryParameters.containsKey('date_to'), isFalse);
      expect(asked.queryParameters.containsKey('range'), isFalse);
    });
  });
}

/// Chooses the segmentation on the register's line: the pick that says which view is shown, then the
/// view itself in the sheet it opens.
Future<void> _toSegments(WidgetTester tester) async {
  await tester.tap(find.byWidgetPredicate((one) => one is ScopePick && one.sign == Signs.layers));
  await tester.pumpAndSettle();
  await tester.tap(find.text('Segments').last);
  for (var i = 0; i < 12; i++) {
    await tester.pump(const Duration(milliseconds: 120));
  }
}

/// A [BuildContext] under the light theme.
///
/// The state-to-tone helpers read their colour from the theme now rather than from a
/// constant, because a semantic tone has to invert: a loss is #B91C1C on white and #F87171
/// on #111A2B, and one value cannot clear 4.5:1 on both. So they need a context, and a plain
/// `test` has none.
Future<BuildContext> themedContext(WidgetTester tester) async {
  late BuildContext captured;
  await tester.pumpWidget(
    MaterialApp(
      theme: AppTheme.light(),
      home: Builder(
        builder: (context) {
          captured = context;
          return const SizedBox.shrink();
        },
      ),
    ),
  );

  return captured;
}
