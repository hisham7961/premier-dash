/// What the error figures on the Outlook screen are errors IN.
///
/// On an intermittent series the engine compares methods on the TOTAL over a held-out window of
/// several buckets rather than on a single bucket, because over one bucket a method with the rate
/// exactly right and one predicting nothing score alike. `Accuracy::basis` has carried that
/// sentence in the payload from the start; this screen did not read it. On the series Croston
/// exists for — a slow mover, and the one a reorder is sized from — the owner read "MAE 0.0000"
/// beside a dashed projection, with nothing anywhere saying the figure was a zero error in a
/// two-bucket total. A zero error reads as a method that is never wrong.
///
/// The band is the other half. It used to be drawn from the per-bucket residuals while the error
/// came from the window totals, so the same card carried a zero error and a ribbon four times the
/// width of the forecast. Now no band is drawn there and the server says why, in the place the
/// band's own sentence goes.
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

const _answer = 'analytics-forecast-trimmed';

const _basisEn =
    'Each figure is the error in the TOTAL over a held-out window of 2 buckets, not in a single '
    'bucket.';
const _basisAr = 'كل رقم هو الخطأ في الإجمالي على نافذة محجوزة من 2 فترة، لا في فترة واحدة.';
const _noBandEn =
    'No band is drawn. On a series this sparse the methods were compared on how much arrives over '
    '2 buckets rather than on which bucket it arrives in.';
const _noBandAr = 'لا يُرسم نطاق. فعلى سلسلة بهذا التناثر قُورنت الطرق على كم يصل خلال 2 فترة.';

Map<String, dynamic> _fixture(String name) =>
    jsonDecode(File('../tools/screens/fixtures/$name.json').readAsStringSync())
        as Map<String, dynamic>;

/// The recorded answer, turned into the sparse-series shape: an error in a window total, and no
/// band, with the server's account of both.
Map<String, dynamic> _sparse(Map<String, dynamic> body) {
  final data = (body['data'] as Map).cast<String, dynamic>();
  final projection = (data['projection'] as Map).cast<String, dynamic>();
  final accuracy = (projection['accuracy'] as Map).cast<String, dynamic>();

  projection['accuracy'] = {...accuracy, 'basis': _basisEn, 'basis_ar': _basisAr};
  projection['interval_shown'] = false;
  projection['interval_basis'] = _noBandEn;
  projection['interval_basis_ar'] = _noBandAr;

  for (final point in (projection['points'] as List).cast<Map<String, dynamic>>()) {
    point['lower'] = null;
    point['upper'] = null;
  }

  data['projection'] = projection;

  return {...body, 'data': data};
}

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
  _ForecastClient({required this.adjust});

  final Map<String, dynamic> Function(Map<String, dynamic>) adjust;

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/analytics/metrics' => 'analytics-metrics',
      '/analytics/dimensions' => 'analytics-dimensions',
      '/analytics/forecast' => _answer,
      _ => null,
    };

    var body = name == null || !File('../tools/screens/fixtures/$name.json').existsSync()
        ? {'data': <dynamic>[], 'meta': <String, dynamic>{}}
        : _fixture(name);

    if (name == _answer) {
      body = adjust(body);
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
    test('the basis travels with the error figures in both languages', () {
      final accuracy = Forecast.from(_sparse(_fixture(_answer))).projection.accuracy!;

      expect(accuracy.published, isTrue);
      expect(accuracy.basisText(false), contains('error in the TOTAL'));
      expect(accuracy.basisText(true), contains('الخطأ في الإجمالي'));
    });

    test('an error in one bucket carries no such sentence', () {
      final accuracy = Forecast.from(_fixture(_answer)).projection.accuracy!;

      expect(accuracy.basisText(false), isNull);
      expect(accuracy.basisText(true), isNull);
    });
  });

  group('the screen', () {
    late AuthController auth;
    late FiltersController filters;

    Future<void> start() async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      auth = AuthController(
        store: _FakeStore(),
        httpClient: _ForecastClient(adjust: _sparse),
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

    testWidgets('the error figures say what they are errors in', (tester) async {
      await start();
      await open(tester);
      await unfold(tester, 'How this was made');

      expect(find.textContaining('error in the TOTAL over a held-out window'), findsWidgets);
    });

    testWidgets('and the missing band says why it is missing', (tester) async {
      await start();
      await open(tester);
      await unfold(tester, 'How this was made');

      // The server's sentence rather than the generic "no band" line, because here the two are
      // the same fact: the comparison was on a total, so a per-bucket ribbon would be a spread
      // of a different quantity.
      expect(find.textContaining('No band is drawn'), findsOneWidget);
    });

    testWidgets('both sentences read in Arabic on the Arabic screen', (tester) async {
      await start();
      await open(tester, locale: 'ar');
      await unfold(tester, 'كيف جرى حساب هذا');

      expect(find.textContaining('الخطأ في الإجمالي'), findsWidgets);
      expect(find.textContaining('لا يُرسم نطاق'), findsOneWidget);
      expect(find.textContaining('error in the TOTAL'), findsNothing);
    });
  });
}
