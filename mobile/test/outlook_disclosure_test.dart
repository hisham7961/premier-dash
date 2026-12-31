/// What the phone does with the parts of an answer that are not figures.
///
/// The engine publishes four fields neither client used to read: `accuracy.reason`,
/// `accuracy.reason_ar` and `accuracy.observations_needed`, which say why an error figure is
/// withheld where one is, and `projection.buckets_excluded` with its two sentences, which says
/// which measured buckets the fit was moved off. Without them a method that was measured over a
/// single held-out window and deliberately not published is indistinguishable from one that
/// scored badly, and a projection fitted on thirty of thirty-five months draws exactly like one
/// fitted on all thirty-five.
///
/// The two payloads are real engine output, not hand-written JSON: they were produced by
/// `/tmp/claude-0/s/893357922305/scratchpad/audit2/wiring/forecast_states.php`, which hands a
/// declared monthly series to `ForecastEngine` and wraps the answer the way
/// `AnalyticsController::forecast()` does.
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
import 'package:premier_dashboard/models/forecast.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/outlook_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// A fit moved off five measured buckets, with a published error over four windows.
const _trimmed = 'analytics-forecast-trimmed';

/// Thirteen months at a horizon of six: every candidate measured once, none published.
const _provisional = 'analytics-forecast-provisional';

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

class _ForecastClient extends http.BaseClient {
  _ForecastClient({required this.answer, this.adjust});

  /// Which recorded answer the forecast endpoint gives.
  final String answer;

  /// One change to that answer, for a state the recorded fixtures do not hold.
  final Map<String, dynamic> Function(Map<String, dynamic>)? adjust;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/analytics/metrics' => 'analytics-metrics',
      '/analytics/dimensions' => 'analytics-dimensions',
      '/analytics/forecast' => answer,
      _ => null,
    };

    var body = name == null || !File('../tools/screens/fixtures/$name.json').existsSync()
        ? {'data': <dynamic>[], 'meta': <String, dynamic>{}}
        : _fixture(name);

    if (name == answer && adjust != null) {
      body = adjust!(body);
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
  group('the envelope', () {
    test('a measured figure that was not published is not an unmeasured one', () {
      final forecast = Forecast.from(_fixture(_provisional));
      final accuracy = forecast.projection.accuracy!;

      // Measured over one held-out window, which is what `folds` says, and published as
      // nothing — which `published` has to report as "no figure", never as "not measured".
      expect(accuracy.folds, 1);
      expect(accuracy.mae, isNull);
      expect(accuracy.published, isFalse);
      expect(accuracy.observationsNeeded, 16);
      expect(accuracy.reasonText(false), contains('compared on, but not published'));
      expect(accuracy.reasonText(true), contains('دون نشرها'));
    });

    test('the two reasons a figure is missing arrive as different sentences', () {
      final considered = Forecast.from(_fixture(_trimmed)).projection.considered;

      final once = considered.firstWhere((c) => c.method == 'seasonal_naive').accuracy!;
      final never = considered.firstWhere((c) => c.method == 'seasonal_trend').accuracy!;
      final published = considered.firstWhere((c) => c.method == 'linear_trend').accuracy!;

      expect(once.folds, 1);
      expect(once.published, isFalse);
      expect(once.reasonText(false), contains('not published'));
      expect(once.observationsNeeded, 36);

      expect(never.folds, 0);
      expect(never.published, isFalse);
      expect(never.reasonText(false), contains('Could not be backtested'));
      expect(never.observationsNeeded, 38);

      expect(published.published, isTrue);
      expect(published.reasonText(false), isNull);
      expect(published.mae, '42826.5678');
    });

    test('the buckets the fit was moved off arrive with the sentence saying why', () {
      final projection = Forecast.from(_fixture(_trimmed)).projection;

      expect(projection.available, isTrue);
      expect(projection.bucketsExcluded, hasLength(5));
      expect(projection.bucketsExcluded.first, '2022-09-01 00:00:00');
      expect(projection.excludedText(false), contains('30 consecutive buckets'));
      expect(projection.excludedText(true), contains('30 فترة متتالية'));
    });

    test('why the chart carries no rings arrives as a sentence, not as silence', () {
      // A period in which most buckets record no trade has no typical bucket to measure an
      // unusual one against, so the server draws no rings and says so (FOR-01). A chart with
      // no rings and nothing printed reads as a period with no surprises in it.
      final body = _fixture(_trimmed);
      final meta = (body['meta'] as Map).cast<String, dynamic>();
      meta['anomalies_unavailable'] = {
        'reason': 'no_baseline',
        'said': {
          'en':
              'Most of this period recorded no trade, so there is no typical month to measure '
              'an unusual one against.',
          'ar': 'أغلب هذه المدة بلا تجارة، فلا شهر معتاد يُقاس عليه غير المعتاد.',
        },
        'needs': null,
        'has': null,
      };
      body['meta'] = meta;

      final forecast = Forecast.from(body);

      expect(forecast.noBaseline['en'], contains('no typical month'));
      expect(forecast.noBaseline['ar'], contains('بلا تجارة'));
    });

    test('an ordinary window carries no such sentence', () {
      expect(Forecast.from(_fixture(_trimmed)).noBaseline, isEmpty);
    });

    test('an unholed series carries no exclusion at all', () {
      final projection = Forecast.from(_fixture(_provisional)).projection;

      expect(projection.bucketsExcluded, isEmpty);
      expect(projection.excludedText(false), isNull);
      expect(projection.excludedText(true), isNull);
    });
  });

  group('the screen', () {
    late AuthController auth;
    late FiltersController filters;

    Future<void> start(
      String answer, {
      Map<String, dynamic> Function(Map<String, dynamic>)? adjust,
    }) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      auth = AuthController(
        store: _FakeStore(),
        httpClient: _ForecastClient(answer: answer, adjust: adjust),
      );
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, {String locale = 'en'}) async {
      tester.view.physicalSize = const Size(900, 4200);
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
          home: OutlookScreen(auth: auth, filters: filters),
        ),
      );

      for (var i = 0; i < 12; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    /// Opens what lies folded under these words.
    Future<void> unfold(WidgetTester tester, String words) async {
      await tester.ensureVisible(find.text(words).first);
      await tester.tap(find.text(words).first);
      for (var i = 0; i < 6; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('says why there is no error figure rather than printing a dash alone', (
      tester,
    ) async {
      await start(_provisional);
      await open(tester);

      // The dash is in the facts row, where the figure would have been...
      expect(find.text('—'), findsWidgets);
      // ...and the sentence that accounts for it is on the screen with it.
      expect(
        find.textContaining('2 windows are needed before an error figure is quoted'),
        findsWidgets,
      );
    });

    testWidgets('Arabic reads the server\'s Arabic sentence, not an English one', (tester) async {
      await start(_provisional);
      await open(tester, locale: 'ar');

      expect(find.textContaining('دون نشرها'), findsWidgets);
      expect(find.textContaining('not published'), findsNothing);
    });

    testWidgets('says beside the chart what the fit was moved off', (tester) async {
      await start(_trimmed);
      await open(tester);
      await unfold(tester, 'Methods considered');
      await unfold(tester, 'What to know of this line');

      expect(
        find.textContaining('Only the 30 consecutive buckets that end this history'),
        findsOneWidget,
      );
      // The two states a candidate's figure can be withheld in, each with its own sentence.
      expect(find.textContaining('Could not be backtested on this history'), findsOneWidget);
      expect(find.textContaining('compared on, but not published'), findsOneWidget);
    });

    testWidgets('and says it in Arabic too', (tester) async {
      await start(_trimmed);
      await open(tester, locale: 'ar');
      await unfold(tester, 'الطرق التي جرى النظر فيها');
      await unfold(tester, 'ما يلزم معرفته عن هذا الخط');

      expect(
        find.textContaining(RegExp('لا يمكن التركيب إلا على .?30.? فترة متتالية')),
        findsOneWidget,
      );
      expect(find.textContaining('تعذّر اختبارها تاريخياً على هذا التاريخ'), findsOneWidget);
    });

    /// The same answer with the rings removed and the server's account of why in their place.
    Map<String, dynamic> withoutABaseline(Map<String, dynamic> body) {
      final meta = (body['meta'] as Map).cast<String, dynamic>();
      meta['anomalies_unavailable'] = {
        'reason': 'no_baseline',
        'said': {
          'en':
              'Most of this period recorded no trade, so there is no typical month to measure '
              'an unusual one against.',
          'ar': 'أغلب هذه المدة بلا تجارة، فلا شهر معتاد يُقاس عليه غير المعتاد.',
        },
      };
      final data = (body['data'] as Map).cast<String, dynamic>();
      data['anomalies'] = <dynamic>[];

      return {...body, 'meta': meta, 'data': data};
    }

    testWidgets('a chart with no rings says whether that is calm or unmeasurable', (tester) async {
      await start(_trimmed, adjust: withoutABaseline);
      await open(tester);
      await unfold(tester, 'What to know of this line');

      expect(
        find.textContaining('no typical month to measure an unusual one against'),
        findsOneWidget,
      );
    });

    testWidgets('and that sentence is the server\'s Arabic one as well', (tester) async {
      await start(_trimmed, adjust: withoutABaseline);
      await open(tester, locale: 'ar');
      await unfold(tester, 'ما يلزم معرفته عن هذا الخط');

      expect(find.textContaining('فلا شهر معتاد يُقاس عليه'), findsOneWidget);
      expect(find.textContaining('no typical month'), findsNothing);
    });
  });
}
