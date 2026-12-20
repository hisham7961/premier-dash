/// Photograph the Outlook screen in the three states its disclosure exists for.
///
/// Not named `*_test.dart`, so `flutter test` does not pick it up: like
/// `test/screen_shots.dart`, which photographs every screen in its ordinary state, it asserts
/// nothing and its output is a folder of pictures. This one exists because the ordinary state
/// is the one state where nothing is withheld — the standing harness answers
/// `/analytics/forecast` from `analytics-forecast-weekly.json`, whose every candidate publishes
/// an error and whose fit read every measured bucket, so none of the sentences this screen now
/// carries would appear in any picture of it.
///
///   cd mobile && flutter test --update-goldens test/outlook_states_shots.dart
///   # pictures land in mobile/test/shots/
///
/// The three answers are real engine output, produced by
/// `/tmp/claude-0/s/893357922305/scratchpad/audit2/wiring/forecast_states.php` and kept in
/// `tools/screens/fixtures/`, which is where both clients read their recorded answers from:
///
///  - `analytics-forecast-trimmed` — a published error over four windows, a fit moved off five
///    measured buckets by a hole, and two candidates whose figures are withheld for the two
///    different reasons.
///  - `analytics-forecast-provisional` — thirteen months at a horizon of six, where every
///    candidate was measured over a single held-out window and none may be published.
///  - `analytics-forecast-holed` — a hole four buckets from the end, where the run that ends
///    the history is too short to test anything and the question is refused.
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
import 'package:premier_dashboard/ui/screens/outlook_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fonts.dart';

/// The fixtures the web screenshot tool reads, read from the repository, not copied: one set
/// of figures for both clients.
final _fixtures = Directory('../tools/screens/fixtures');

Map<String, dynamic> _fixture(String name) =>
    jsonDecode(File('${_fixtures.path}/$name.json').readAsStringSync()) as Map<String, dynamic>;

/// A token store that never touches the keychain.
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

class _FixtureClient extends http.BaseClient {
  _FixtureClient();

  /// Which recorded answer `/analytics/forecast` gives, set per picture.
  String forecast = 'analytics-forecast-trimmed';

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/analytics/metrics' => 'analytics-metrics',
      '/analytics/dimensions' => 'analytics-dimensions',
      '/analytics/forecast' => forecast,
      _ => null,
    };

    final body = name == null || !File('${_fixtures.path}/$name.json').existsSync()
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

void main() {
  late AuthController auth;
  late FiltersController filters;
  late _FixtureClient client;

  setUpAll(loadTestFonts);

  setUp(() async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.theme': 'light',
      'premier.locale': 'ar',
    });

    client = _FixtureClient();
    auth = AuthController(store: _FakeStore(), httpClient: client);
    filters = FiltersController();

    await auth.bootstrap(biometricRequired: false);
  });

  Future<void> shoot(
    WidgetTester tester,
    String name,
    String answer, {
    required String locale,
    required Brightness brightness,
    // Tall, because the sentences this harness exists for are below the chart and below the
    // facts: a cropped picture would show exactly the part that was never in doubt.
    Size size = const Size(390, 2200),
  }) async {
    client.forecast = answer;

    tester.view.physicalSize = size * 3;
    tester.view.devicePixelRatio = 3;
    addTearDown(tester.view.reset);

    // The app asks the server in the reader's language, and these sentences are composed on
    // the server, so the request has to be told as well as the interface.
    auth.setApiLocale(locale);
    addTearDown(() => auth.setApiLocale('ar'));

    await tester.pumpWidget(
      MaterialApp(
        debugShowCheckedModeBanner: false,
        theme: withTestFont(brightness == Brightness.dark ? AppTheme.dark() : AppTheme.light()),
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

    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('shots/$name-$locale-${brightness.name}.png'),
    );
  }

  for (final theme in [
    (locale: 'ar', brightness: Brightness.light),
    (locale: 'ar', brightness: Brightness.dark),
    (locale: 'en', brightness: Brightness.light),
    (locale: 'en', brightness: Brightness.dark),
  ]) {
    final suffix = '${theme.locale}-${theme.brightness.name}';

    testWidgets('outlook trimmed ($suffix)', (tester) async {
      await shoot(
        tester,
        'outlook-trimmed',
        'analytics-forecast-trimmed',
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('outlook provisional ($suffix)', (tester) async {
      await shoot(
        tester,
        'outlook-provisional',
        'analytics-forecast-provisional',
        locale: theme.locale,
        brightness: theme.brightness,
      );
    });

    testWidgets('outlook refused ($suffix)', (tester) async {
      await shoot(
        tester,
        'outlook-holed',
        'analytics-forecast-holed',
        locale: theme.locale,
        brightness: theme.brightness,
        size: const Size(390, 1400),
      );
    });
  }
}
