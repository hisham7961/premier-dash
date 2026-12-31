/// Outlook, as the phone reads it and as it draws it.
///
/// What is worth a test here: that the projection's envelope survives the trip whole — the
/// method, its measured error, the methods it beat and the sentence saying what a projection
/// is not; that figures stay strings all the way to the screen, because a double would hand
/// the phone a rounding the backend took care to avoid; that an answer with too little
/// history says so instead of drawing a line; that a bucket the detector marked is reported
/// with its gap and with no claim about its cause; and that the question the phone sends is
/// the reader's own, filters included.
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
import 'package:premier_dashboard/ui/kit/kit.dart' show Digits;
import 'package:premier_dashboard/ui/screens/outlook_screen.dart';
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

class _ForecastClient extends http.BaseClient {
  _ForecastClient({this.answer = 'analytics-forecast-weekly'});

  /// Which recorded answer the forecast endpoint gives, so a test can ask the same screen
  /// about a history too short to project.
  final String answer;
  final List<Uri> asked = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    asked.add(request.url);
    final path = request.url.path.replaceFirst('/api/v1', '');

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/analytics/metrics' => 'analytics-metrics',
      '/analytics/dimensions' => 'analytics-dimensions',
      '/analytics/forecast' => answer,
      _ => null,
    };

    final body = name == null || !File('../tools/screens/fixtures/$name.json').existsSync()
        ? {'data': <dynamic>[], 'meta': <String, dynamic>{}}
        : _fixture(name);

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

/// A history too short to project, in the shape the engine answers with.
Map<String, dynamic> get _tooShort => {
  'data': {
    'history': [
      {'bucket': '2026-10-01 00:00:00', 'value': '1000.000'},
      {'bucket': '2026-11-01 00:00:00', 'value': '1100.000'},
    ],
    'projection': {
      'available': false,
      'reason': 'There is not enough recorded history for a forecast yet. It takes at least 4 full months, and 2 months are recorded.',
      'reason_ar': 'لا يكفي المسجَّل حتى الآن لإعطاء توقّع. يلزم ما لا يقل عن 4 أشهر مكتملة، والمسجَّل شهران.',
      'observations_needed': 4,
      'observations_available': 2,
      'points': <dynamic>[],
      'considered': <dynamic>[],
    },
    'anomalies': <dynamic>[],
  },
  'meta': {
    'metric': 'revenue',
    'grain': 'month',
    'horizon': 6,
    'observations': 2,
    'buckets_not_measured': 0,
    'buckets_incomplete': 1,
    'currency': 'KWD',
    'currency_decimals': 3,
    'methods': <dynamic>[],
  },
};

void main() {
  group('Forecast', () {
    test('reads the projection and everything said about how it was made', () {
      final forecast = Forecast.from(_fixture('analytics-forecast-weekly'));

      expect(forecast.projection.available, isTrue);
      expect(forecast.projection.method, 'linear_trend');
      expect(forecast.projection.methodName(false), isNotEmpty);
      expect(forecast.projection.methodName(true), isNotNull);
      expect(forecast.projection.methodologyText(true), isNotNull);

      // The sentence the screen exists to carry, in both languages.
      expect(forecast.projection.caveatText(false), contains('not a commitment'));
      expect(forecast.projection.caveatText(true), isNotEmpty);

      expect(forecast.projection.accuracy!.mae, isNotNull);
      expect(forecast.projection.accuracy!.folds, greaterThan(0));
      expect(forecast.projection.points, hasLength(forecast.horizon));
    });

    test('keeps every figure a string, digit for digit', () {
      final forecast = Forecast.from(_fixture('analytics-forecast-weekly'));
      final point = forecast.projection.points.first;

      // Parsing to a double on the way in would round what the backend was careful not to.
      expect(point.value, isA<String>());
      expect(point.value, contains('.'));
      expect(forecast.history.first.value, isA<String>());
      expect(forecast.projection.accuracy!.mae, isA<String>());
    });

    test('reports the methods it beat, and the ones it could not score', () {
      final forecast = Forecast.from(_fixture('analytics-forecast-weekly'));
      final considered = forecast.projection.considered;

      expect(considered.length, greaterThan(1));
      expect(considered.map((c) => c.method), contains('linear_trend'));
      // Every candidate carries both labels, so neither language reads a method name in the
      // other one.
      for (final candidate in considered) {
        expect(candidate.name(true), isNotEmpty);
        expect(candidate.name(false), isNotEmpty);
      }
    });

    test('a marked bucket states its gap and claims nothing about its cause', () {
      final forecast = Forecast.from(_fixture('analytics-forecast-weekly'));
      final anomaly = forecast.anomalies.single;

      expect(anomaly.direction, 'unusually_low');
      expect(anomaly.bucket, '2025-12-06 00:00:00');
      expect(anomaly.observed, isNotEmpty);
      expect(anomaly.expected, isNotEmpty);
      expect(anomaly.deviation.startsWith('-'), isTrue);
      // The bucket is one of the measured ones, so the chart can ring it.
      expect(forecast.history.map((h) => h.bucket), contains(anomaly.bucket));
      expect(forecast.flagged, contains(anomaly.bucket));
    });

    test('says how many buckets it had, and how many it had to leave out', () {
      final forecast = Forecast.from(_fixture('analytics-forecast-weekly'));

      expect(forecast.observations, forecast.history.length);
      expect(forecast.bucketsIncomplete, greaterThanOrEqualTo(0));
      expect(forecast.currency, 'KWD');
      expect(forecast.currencyDecimals, 3);
      expect(forecast.methods, isNotEmpty);
      expect(forecast.methods.first.minimumObservations, greaterThan(0));
    });

    test('a window longer than one page says so in both languages', () {
      // The server pages a long window from its recent end and reports what fell off the far
      // end. A handset that parsed the count and printed nothing would be the same defect as
      // the server not sending it: the chart starts later than the window the reader asked for
      // and the axis cannot say why.
      final forecast = Forecast.from({
        'data': {'history': [], 'projection': null, 'anomalies': []},
        'meta': {'buckets_dropped': 100, 'buckets_incomplete': 1},
      });

      expect(forecast.bucketsDropped, 100);

      for (final arabic in [true, false]) {
        final text = Strings(Locale(arabic ? 'ar' : 'en'))
            .plural('outlook.dropped', forecast.bucketsDropped);

        expect(
          text,
          isNot('outlook.dropped'),
          reason: 'no words for this in ${arabic ? 'ar' : 'en'}',
        );
        expect(text, contains('100'));
      }

      // One is its own sentence in both languages, and Arabic has a dual as well.
      expect(const Strings(Locale('en')).plural('outlook.dropped', 1), isNot(contains('1 ')));
      expect(const Strings(Locale('ar')).plural('outlook.dropped', 2), contains('فترتين'));
    });

    test('a history too short carries what it would need, not a line', () {
      final forecast = Forecast.from(_tooShort);

      expect(forecast.projection.available, isFalse);
      expect(forecast.projection.points, isEmpty);
      expect(forecast.projection.needed, 4);
      expect(forecast.projection.has, 2);
      expect(forecast.projection.reasonText(true), contains('لا يكفي المسجَّل'));
    });
  });

  group('the screen', () {
    late AuthController auth;
    late FiltersController filters;
    late _ForecastClient client;

    Future<void> start(String answer) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _ForecastClient(answer: answer);
      auth = AuthController(store: _FakeStore(), httpClient: client);
      filters = FiltersController();
      await auth.bootstrap(biometricRequired: false);
    }

    Future<void> open(WidgetTester tester, {String locale = 'en'}) async {
      tester.view.physicalSize = const Size(900, 3600);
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

    testWidgets('shows the method, its error and what a projection is not', (tester) async {
      await start('analytics-forecast-weekly');
      await open(tester);
      await unfold(tester, 'Methods considered');

      expect(find.text('Outlook'), findsOneWidget);
      expect(find.text('How this was made'), findsOneWidget);
      // The method that was used, and the sheet that offers it.
      expect(find.text('Straight-line trend'), findsOneWidget);
      expect(find.text('Straight-line trend (used)'), findsOneWidget);
      // The measured error, with its currency, rather than a bare number.
      expect(find.text('49,080.730 KWD'), findsWidgets);
      expect(find.textContaining('it is not a commitment', findRichText: true), findsOneWidget);

      await unfold(tester, 'Chosen by backtest');
      expect(find.text('Straight-line trend'), findsNWidgets(2));
    });

    testWidgets('names the marked bucket and says nothing about why', (tester) async {
      await start('analytics-forecast-weekly');
      await open(tester);

      expect(find.text('Unusual periods'), findsOneWidget);
      expect(find.textContaining('Lower than usual'), findsOneWidget);
      final recorded = tester
          .widgetList<Digits>(find.byType(Digits))
          .where((one) => '${one.value}' == '70551.359');
      expect(recorded, hasLength(1));
      expect(recorded.single.currency, 'KWD');
      expect(find.text('Nothing in this history stands out.'), findsNothing);
    });

    testWidgets('asks the reader\'s own question, filters included', (tester) async {
      await start('analytics-forecast-weekly');
      await open(tester);

      final call = client.asked.firstWhere((u) => u.path.endsWith('/analytics/forecast'));

      expect(call.queryParameters['metric'], 'revenue');
      expect(call.queryParameters['horizon'], '6');
      expect(call.queryParameters['range'], 'last_30_days');
      expect(call.queryParameters['tax'], 'excluding');
      // No grain: the period decides, and the chip then says what it decided.
      expect(call.queryParameters.containsKey('grain'), isFalse);
    });

    testWidgets('Arabic reads the server\'s Arabic, not an English fallback', (tester) async {
      await start('analytics-forecast-weekly');
      await open(tester, locale: 'ar');
      await unfold(tester, 'الطرق التي جرى النظر فيها');

      expect(find.text('نظرة مستقبلية'), findsOneWidget);
      // The method that was used, and the sheet that offers it.
      expect(find.text('الاتجاه الخطي'), findsOneWidget);
      expect(find.text('الاتجاه الخطي (المستخدمة)'), findsOneWidget);
      expect(find.text('كيف جرى حساب هذا'), findsOneWidget);
      expect(find.textContaining('أدنى من المعتاد'), findsOneWidget);

      await unfold(tester, 'تُختار بالاختبار الرجعي');
      expect(find.text('الاتجاه الخطي'), findsNWidgets(2));
    });
  });
}
