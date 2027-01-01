/// The Statistics Centre and the Data Explorer, as the phone reads them and as it draws
/// them.
///
/// What is worth a test here: that an answer's envelope survives the trip intact — the rows
/// keyed by dimension, the totals, the figures the engine recounted rather than added, and
/// an estimate's reason in the reader's own language; that the filter the phone sends is the
/// one the engine reads, including the tax presentation, which has four values and not two;
/// that the windows the sheet offers resolve to the same days the server resolves them to,
/// because a list opened under a figure has to be that figure's records; and that the two
/// screens actually draw what the fixtures contain.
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
import 'package:premier_dashboard/models/analysis.dart';
import 'package:premier_dashboard/models/metric.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/act.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/screens/explorer_screen.dart';
import 'package:premier_dashboard/ui/screens/statistics_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// The same recorded answers the web screenshot tool uses, read from the repository rather
/// than copied, so both clients are judged against identical figures.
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

/// Answers the intelligence endpoints from the fixtures and records what was asked, so a
/// test can assert on the query the screen actually sent.
class _IntelligenceClient extends http.BaseClient {
  final List<Uri> asked = [];

  /// What `/statistics` gives in place of the recorded answer.
  Map<String, dynamic>? instead;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');
    if (instead case final answer? when path == '/statistics') return _json(answer, request);

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/statistics' => 'statistics',
      '/analytics/metrics' => 'analytics-metrics',
      '/analytics/dimensions' => 'analytics-dimensions',
      '/saved-analyses' => 'saved-analyses',
      _ when path.startsWith('/statistics/panels/') =>
        'panel-${path.split('/').last.replaceAll('_', '-')}',
      _ => null,
    };

    if (name == null) {
      return _json({'data': <dynamic>[], 'meta': <String, dynamic>{}}, request);
    }

    final file = File('../tools/screens/fixtures/$name.json');

    // A panel without a recorded answer comes back empty rather than failing: the screen
    // under test is the Centre, not the twenty-six panels.
    return _json(
      file.existsSync()
          ? jsonDecode(file.readAsStringSync()) as Map<String, dynamic>
          : {
              'data': {'rows': <dynamic>[], 'totals': <String, dynamic>{}, 'metrics': <dynamic>[]},
              'meta': <String, dynamic>{},
            },
      request,
    );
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
  group('AnalysisResult', () {
    test('reads rows keyed by dimension, not by position', () {
      final result = AnalysisResult.from(_fixture('panel-company-comparison'));

      expect(result.rows, isNotEmpty);
      // The engine writes `{"company": 1}` and `{"company": "Cedarline…"}`. Reading these
      // as lists printed nothing at all on the web, which is how the bug was found.
      expect(result.rows.first.keys.keys, contains('company'));
      expect(result.rows.first.label, isNotNull);
      expect(result.rows.first.label!.length, greaterThan(2));
      expect(result.rows.first.bucket, isNull);
    });

    test('keeps every figure as its envelope, digit for digit', () {
      final result = AnalysisResult.from(_fixture('panel-company-comparison'));
      final revenue = result.rows.first.metrics['revenue']!;

      expect(revenue.state, MetricState.ok);
      expect(revenue.raw, isA<String>());
      expect(revenue.currency, 'KWD');
      expect(revenue.decimals, 3);
      // No parse, no double, no rounding on the way to the screen.
      expect('${revenue.raw}'.contains('.'), isTrue);
    });

    test('names the figures that were recounted rather than added', () {
      final result = AnalysisResult.from(_fixture('panel-company-comparison'));

      // A margin cannot be summed down a column; the engine recomputes it from both totals
      // at every level. The footer has to say so, or a reader checking the arithmetic by
      // eye concludes the total is wrong.
      expect(result.recounted, contains('margin_percent'));
      expect(result.recounted, isNot(contains('revenue')));
      expect(result.definition('revenue')!.totalsBySum, isTrue);
      expect(result.definition('margin_percent')!.aggregation, 'ratio');
    });

    test('keeps what an order of several kinds of unit is worth, and says nothing otherwise', () {
      final body = _fixture('panel-company-comparison');
      expect(AnalysisResult.from(body).conditions.orderNote, isEmpty);

      final noted = AnalysisConditions.from({
        'order_note': {'en': 'By their number alone.', 'ar': 'بحسب العدد وحده.'},
      });
      expect(noted.orderNote['en'], 'By their number alone.');
      expect(noted.orderNote['ar'], isNotEmpty);
    });

    test('carries an estimate reason in both languages', () {
      final result = AnalysisResult.from(_fixture('panel-company-comparison'));
      final profit = result.totals['gross_profit']!;

      expect(profit.isEstimate, isTrue);
      expect(profit.basis, isNotNull);
      expect(profit.basisAr, isNotNull);
      expect(profit.basisIn(true), profit.basisAr);
      expect(profit.basisIn(false), profit.basis);
    });

    /*
     * The server sends a basis one of two ways, and the handset has to read both.
     *
     * A short code — `current_standard_cost` — is a dictionary key and has to be looked up.
     * A sentence the server already wrote in both languages has to be printed as it stands.
     * A code has no spaces in it and that is the whole distinction, the same rule the web
     * client applies.
     *
     * This is pinned because the two widgets that draw a basis each had half of it: the KPI
     * tile looked every basis up as a key, so a partly-costed gross profit printed as
     * "metric.basis.Computed over the 8 of 10 lines…" — the prefix on screen, in English,
     * whichever language the reader had chosen. The analysis table printed every basis raw,
     * so a code would have printed as "current_standard_cost".
     */
    test('a basis is looked up when it is a code and printed when it is a sentence', () {
      final result = AnalysisResult.from(_fixture('panel-company-comparison'));
      final profit = result.totals['gross_profit']!;

      String lookup(String key, String ifUnknown) => key == 'metric.basis.current_standard_cost'
          ? "Today's cost, not the cost it was bought at."
          : ifUnknown;

      // The sentence the server wrote, in each language, with nothing added to the front.
      expect(profit.basisText(false, lookup, 'Estimate'), profit.basis);
      expect(profit.basisText(true, lookup, 'Estimate'), profit.basisAr);
      expect(profit.basisText(false, lookup, 'Estimate'), isNot(contains('metric.basis.')));

      // And a code, resolved through the dictionary rather than printed.
      const coded = Metric(
        state: MetricState.estimated,
        raw: '100.000',
        basis: 'current_standard_cost',
      );
      expect(
        coded.basisText(false, lookup, 'Estimate'),
        "Today's cost, not the cost it was bought at.",
      );

      // A code this build has no sentence for degrades to the generic note, never to a key.
      const unknown = Metric(
        state: MetricState.estimated,
        raw: '100.000',
        basis: 'some_future_basis',
      );
      expect(unknown.basisText(false, lookup, 'Estimate'), 'Estimate');

      // No basis at all is no note, rather than an empty line under the figure.
      const bare = Metric(state: MetricState.estimated, raw: '100.000');
      expect(bare.basisText(false, lookup, 'Estimate'), isNull);
    });

    test('states the conditions the answer holds under', () {
      final result = AnalysisResult.from(_fixture('panel-company-comparison'));

      expect(result.conditions.currency, 'KWD');
      expect(result.conditions.tax, 'excluding');
      expect(result.conditions.start, isNotNull);
      expect(result.conditions.end, isNotNull);
      expect(result.conditions.dimensions, ['company']);
      expect(result.conditions.sourceSentences(true).first, isNotEmpty);
      expect(result.conditions.sourceSentences(false).first, isNotEmpty);
    });

    test('a breakdown is not a series and a series is not a breakdown', () {
      final breakdown = AnalysisResult.from(_fixture('panel-company-comparison'));
      final series = AnalysisResult.from(_fixture('panel-company-trend'));

      expect(breakdown.isSeries, isFalse);
      expect(series.conditions.grain, isNotNull);
      expect(series.isSeries, isTrue);
    });

    test('total groups is what the filtered data holds, not what came back', () {
      final result = AnalysisResult.from(_fixture('panel-product-ranking'));

      expect(result.totalGroups, greaterThanOrEqualTo(result.rows.length));
    });
  });

  group('StatisticsCentre', () {
    test('reads the sections, the choices and the coverage', () {
      final centre = StatisticsCentre.from(_fixture('statistics'));

      expect(centre.sections, isNotEmpty);
      expect(centre.sections.first.panels, isNotEmpty);
      expect(centre.taxPresentations.map((t) => t.id), [
        'excluding',
        'including',
        'tax_only',
        'breakdown',
      ]);
      expect(centre.grains.map((g) => g.id), contains('week'));
      expect(centre.ranges, contains('last_365_days'));
      expect(centre.totalPanels, greaterThan(0));
    });

    test('a panel declares its question rather than describing a screen', () {
      final centre = StatisticsCentre.from(_fixture('statistics'));
      final panels = {
        for (final s in centre.sections)
          for (final p in s.panels) p.id: p,
      };

      expect(panels['company_trend']!.metrics, contains('revenue'));
      expect(panels['company_trend']!.autoGrain, isTrue);
      expect(panels['company_trend']!.visualisation, 'line');
      expect(panels['company_comparison']!.dimensions, ['company']);
      expect(panels['company_comparison']!.autoGrain, isFalse);
    });

    test('names every panel in both languages', () {
      final centre = StatisticsCentre.from(_fixture('statistics'));

      for (final section in centre.sections) {
        expect(section.name(true), isNotEmpty);
        expect(section.name(false), isNotEmpty);
        expect(section.name(true), isNot(section.name(false)));

        for (final panel in section.panels) {
          expect(panel.name(true), isNotEmpty, reason: '${panel.id} has no Arabic name');
          expect(panel.about(true), isNotEmpty, reason: '${panel.id} has no Arabic description');
        }
      }
    });
  });

  group('what a panel is ordered by', () {
    StatisticsPanelInfo panel({List<String> dimensions = const ['product'], String? sort}) =>
        StatisticsPanelInfo(
          id: 'any',
          section: 'product',
          label: 'Any',
          labelAr: 'أي',
          description: '',
          descriptionAr: '',
          metrics: const ['average_price', 'revenue'],
          dimensions: dimensions,
          sort: sort,
          visualisation: 'ranking',
          autoGrain: dimensions.isEmpty,
          limit: 50,
        );

    test('is the figure the server sorts by, and no figure where it runs over time', () {
      expect(panel(sort: 'revenue').orderedBy, 'revenue');
      expect(panel(sort: 'revenue').isRankedByFirst, isFalse);
      expect(panel().orderedBy, 'average_price');
      expect(panel().isRankedByFirst, isTrue);
      expect(panel(dimensions: const []).orderedBy, isNull);
    });
  });

  group('the filter the engine reads', () {
    test('sends a tax presentation, not a tax basis', () {
      final filters = FiltersController();

      expect(filters.analyticsQuery['tax'], 'excluding');
      expect(filters.analyticsQuery.containsKey('tax_basis'), isFalse);

      filters.setTax('breakdown');
      expect(filters.analyticsQuery['tax'], 'breakdown');
    });

    test('keeps the older endpoints in step with the engine', () {
      final filters = FiltersController();

      filters.setTax('including');
      expect(filters.taxBasis, 'including_tax');

      // Tax-only is not "including tax": the older endpoints have no word for it, so they
      // keep the exclusive basis rather than being handed a value they would misread.
      filters.setTax('tax_only');
      expect(filters.taxBasis, 'excluding_tax');

      filters.setTaxBasis('including_tax');
      expect(filters.tax, 'including');
    });

    test('refuses a presentation the engine does not have', () {
      final filters = FiltersController();
      filters.setTax('nonsense');

      expect(filters.tax, 'excluding');
    });

    test('resolves the new windows to the same days the server does', () {
      final filters = FiltersController();
      // A Sunday. The business week starts on Saturday here, which is neither Dart's
      // Monday nor its Sunday, and getting it wrong is what made every weekly bucket on the
      // server read zero.
      final sunday = DateTime(2026, 12, 13);

      filters.setPreset('this_week');
      expect(filters.window(sunday), (DateTime(2026, 12, 12), sunday));

      filters.setPreset('last_week');
      expect(filters.window(sunday), (DateTime(2026, 12, 5), DateTime(2026, 12, 11)));

      filters.setPreset('last_quarter');
      expect(filters.window(sunday), (DateTime(2026, 7, 1), DateTime(2026, 9, 30)));

      filters.setPreset('month_to_date');
      expect(filters.window(sunday), (DateTime(2026, 12, 1), sunday));

      filters.setPreset('last_14_days');
      expect(filters.window(sunday), (DateTime(2026, 11, 30), sunday));
    });

    test('the first quarter looks back into the previous year', () {
      final filters = FiltersController()..setPreset('last_quarter');

      expect(filters.window(DateTime(2026, 2, 10)), (
        DateTime(2025, 10, 1),
        DateTime(2025, 12, 31),
      ));
    });

    test('every window the sheet offers has a name in both languages', () {
      const en = Strings(Locale('en'));
      const ar = Strings(Locale('ar'));

      for (final preset in FiltersController.enginePresets) {
        expect(en('range.$preset'), isNot('range.$preset'), reason: '$preset has no English name');
        expect(ar('range.$preset'), isNot('range.$preset'), reason: '$preset has no Arabic name');
        expect(ar('range.$preset'), isNot(en('range.$preset')), reason: '$preset is untranslated');
      }
    });
  });

  group('the screens', () {
    late AuthController auth;
    late FiltersController filters;
    late _IntelligenceClient client;

    setUp(() async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _IntelligenceClient();
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    });

    Future<void> open(WidgetTester tester, Widget screen, {String locale = 'en'}) async {
      // Tall enough that the whole page is built: a ListView does not build what is off
      // screen, and the panels this is judged on are below the fold at a phone's height.
      tester.view.physicalSize = const Size(900, 3000);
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

    testWidgets('the Centre lists its sections and draws its panels', (tester) async {
      await open(tester, StatisticsScreen(auth: auth, filters: filters));

      expect(find.text('Statistics Centre'), findsOneWidget);
      expect(find.text('Company performance'), findsOneWidget);
      expect(find.text('Revenue over time'), findsOneWidget);
      expect(find.text('Company against company'), findsOneWidget);

      // Every panel asked under the reader's own filters, and the tax presentation went
      // with each request rather than only with the first.
      final panelCalls = client.asked.where((u) => u.path.contains('/statistics/panels/'));
      expect(panelCalls, isNotEmpty);
      for (final call in panelCalls) {
        expect(call.queryParameters['tax'], 'excluding');
        expect(call.queryParameters['range'], 'last_30_days');
      }
    });

    testWidgets('a single section still says what it holds', (tester) async {
      final answer = jsonDecode(
        File('../tools/screens/fixtures/statistics.json').readAsStringSync(),
      ) as Map<String, dynamic>;
      final only = (answer['data'] as List).first as Map<String, dynamic>;
      client.instead = {
        ...answer,
        'data': [only],
      };
      await open(tester, StatisticsScreen(auth: auth, filters: filters));
      final about = StatisticsSection.from(only).about(false);
      expect(find.text(about), findsNothing);

      await tester.tap(find.text(StatisticsSection.from(only).name(false)).first);
      for (var at = 0; at < 8; at++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
      expect(find.text(about), findsOneWidget);
    });

    /// A panel opened on its own. The parity matrix claimed this screen was photographed and
    /// it had no coverage of any kind, which is how a control that silently sorts the rows
    /// already on the screen — rather than asking the server to sort everything the filters
    /// cover — would have gone unnoticed.
    testWidgets('a panel re-sorts and re-buckets on the server, not in the list', (tester) async {
      const panel = StatisticsPanelInfo(
        id: 'product_ranking',
        section: 'product',
        label: 'Best-selling products',
        labelAr: 'أكثر المنتجات مبيعاً',
        description: 'Net revenue by product over the period.',
        descriptionAr: 'صافي الإيراد لكل منتج خلال الفترة.',
        metrics: ['revenue'],
        dimensions: ['product'],
        visualisation: 'ranking',
        autoGrain: false,
        limit: 50,
      );

      await open(tester, PanelScreen(auth: auth, filters: filters, panel: panel));

      Uri lastPanelCall() =>
          client.asked.lastWhere((u) => u.path.contains('/statistics/panels/product_ranking'));

      // It arrives on the panel's own defaults.
      expect(lastPanelCall().queryParameters['direction'], 'desc');
      expect(lastPanelCall().queryParameters['limit'], '50');

      // Choosing a direction asks again, with the new direction. The point is that the request changed: re-ordering
      // the fifty rows in hand would answer a different question from "the fifty lowest in everything the filters
      // cover".
      await tester.tap(find.byIcon(Signs.tune));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Lowest first'));
      await tester.pumpAndSettle();

      expect(lastPanelCall().queryParameters['direction'], 'asc');

      await tester.tap(find.text('100 rows'));
      await tester.pumpAndSettle();

      expect(lastPanelCall().queryParameters['limit'], '100');
      // And the reader's standing filters went with every one of them.
      expect(lastPanelCall().queryParameters['tax'], 'excluding');
      expect(lastPanelCall().queryParameters['range'], 'last_30_days');
    });

    testWidgets('a company name is drawn as it was typed', (tester) async {
      await open(tester, StatisticsScreen(auth: auth, filters: filters));

      final names = AnalysisResult.from(_fixture('panel-company-comparison')).rows
          .map((r) => r.label!);

      for (final name in names) {
        expect(find.text(name), findsWidgets, reason: '$name is not on the page');
      }
    });

    testWidgets('the Centre reads in Arabic too', (tester) async {
      await open(
        tester,
        StatisticsScreen(auth: auth, filters: filters),
        locale: 'ar',
      );

      expect(find.text('مركز الإحصاء'), findsOneWidget);
      expect(find.text('أداء الشركة'), findsOneWidget);
      expect(find.text('الإيرادات عبر الزمن'), findsOneWidget);
    });

    testWidgets('the Explorer will not run a question with no figures in it', (tester) async {
      await open(tester, ExplorerScreen(auth: auth, filters: filters));

      expect(find.text('Data Explorer'), findsOneWidget);
      expect(find.text('Pick at least one figure'), findsOneWidget);

      final run = tester.widget<Act>(
        find.ancestor(of: find.text('Run'), matching: find.byType(Act)),
      );
      expect(run.onPressed, isNull);

      // Nothing was asked of the engine: the vocabulary, and not a query.
      expect(client.asked.where((u) => u.path.contains('/statistics/explore')), isEmpty);
    });

    testWidgets('the Explorer offers only figures this reader may see', (tester) async {
      await open(tester, ExplorerScreen(auth: auth, filters: filters));
      await tester.tap(find.text('Pick at least one figure'));
      for (var i = 0; i < 10; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }

      final offered = ((_fixture('analytics-metrics')['data'] as List).first as Map)['label'];
      expect(find.text('$offered'), findsWidgets);
    });

    /// A question whose figures are already chosen, so the screen opens on them.
    SavedAnalysis asking(List<String> metrics) => SavedAnalysis(
      id: 1,
      name: 'Tax basis',
      description: '',
      kind: 'analysis',
      definition: {
        'metrics': metrics,
        'dimensions': <String>['customer'],
        'limit': 20,
      },
      shared: false,
      mine: true,
    );

    testWidgets('the Explorer names the figures the tax switch cannot move', (tester) async {
      filters.setTax('including');

      await open(
        tester,
        ExplorerScreen(
          auth: auth,
          filters: filters,
          opening: asking(['revenue', 'average_order_value', 'margin_percent']),
        ),
      );

      // Revenue has a gross sibling recorded against it and turns gross. The other two are
      // computed from net columns and stay net, and a gross revenue beside a net average
      // reads as one basis unless the screen says otherwise.
      expect(find.textContaining('Stays net of tax, having no gross basis'), findsOneWidget);
      expect(find.textContaining('Average order value'), findsWidgets);
      expect(find.textContaining('Gross margin (orders)'), findsWidgets);
    });

    testWidgets('the Explorer says nothing of the kind on the net reading', (tester) async {
      // The default setting. Every figure is net here, so the sentence would be noise, and a
      // caveat printed under every question stops being read.
      expect(filters.tax, 'excluding');

      await open(
        tester,
        ExplorerScreen(
          auth: auth,
          filters: filters,
          opening: asking(['revenue', 'average_order_value', 'margin_percent']),
        ),
      );

      expect(find.textContaining('Stays net of tax'), findsNothing);
    });

    testWidgets('an Arabic reader is told the same thing in Arabic', (tester) async {
      filters.setTax('including');

      await open(
        tester,
        ExplorerScreen(
          auth: auth,
          filters: filters,
          opening: asking(['revenue', 'average_order_value']),
        ),
        locale: 'ar',
      );

      expect(find.textContaining('تبقى بدون الضريبة'), findsOneWidget);
      expect(find.textContaining('متوسط قيمة الطلب'), findsWidgets);
    });
  });
}
