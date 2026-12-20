/// Dashboards somebody built for themselves, as the phone reads them — V3 §38.
///
/// Three things are worth a test here, and none of them is layout.
///
/// A widget the reader may not see is DRAWN, saying so. The whole point of a shared
/// dashboard that cannot grant anything is that the reader can tell they are being shown
/// less than it holds; a tile that simply vanished would hide exactly that.
///
/// A total is a different shape with a comparison than without one, and reading one as the
/// other is how a dashboard comes to show a percentage where a figure belongs.
///
/// A panel widget goes where the SERVER said, from its own registry — never where a stored
/// layout asked, because a layout can be written by somebody else.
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
import 'package:premier_dashboard/models/dashboards.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/dashboards_screen.dart';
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

class _DashboardsClient extends http.BaseClient {
  _DashboardsClient({this.render = 'dashboard-render'});

  /// Which recorded render this reader gets: the whole dashboard, or the one where two of
  /// its widgets are closed to them.
  final String render;
  final List<String> asked = [];

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    asked.add(path);

    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/dashboards' => 'dashboards',
      '/dashboards/catalogue' => 'dashboard-catalogue',
      '/dashboards/1' => 'dashboard-show',
      '/dashboards/1/render' => render,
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

void main() {
  group('the answer', () {
    test('reads a dashboard the server answered in full', () {
      final rendered = RenderedDashboard.from(_fixture('dashboard-render'));

      expect(rendered.widgets, isNotEmpty);
      expect(rendered.refused, 0);
      expect(rendered.dashboard.widgetCount, rendered.widgets.length);

      final figure = rendered.widgets.firstWhere((w) => w.kind == 'kpi');
      expect(figure.state, BuiltWidgetState.ok);
      expect(figure.metrics, isNotEmpty);
      expect(figure.figure(figure.metrics.first).isAvailable, isTrue);
    });

    test('a refusal keeps its reason and carries no figures', () {
      final rendered = RenderedDashboard.from(_fixture('dashboard-render-limited'));

      expect(rendered.refused, 2);

      final closed = rendered.widgets
          .where((w) => w.state == BuiltWidgetState.notPermitted)
          .toList();
      expect(closed, hasLength(2));

      for (final widget in closed) {
        expect(widget.reason, isNotNull);
        expect(widget.reason, isNotEmpty);
        expect(widget.answer, isNull);
        expect(widget.totals, isEmpty);
      }
    });

    test('a delta is read as the period figure, not as its movement', () {
      // The shape the comparison engine sends. Without a comparison the same slot holds the
      // metric envelope itself, and reading one as the other is the bug this guards.
      final widget = BuiltWidget.from({
        'id': 'w1',
        'kind': 'kpi',
        'state': 'ok',
        'metrics': ['revenue'],
        'totals': {
          'revenue': {
            'current': {'state': 'ok', 'value': '4400.000', 'currency': 'KWD'},
            'comparison': {'state': 'ok', 'value': '4000.000', 'currency': 'KWD'},
            'percent': {'state': 'ok', 'value': '10.0'},
            'direction': 'up',
          },
        },
        'rows': <dynamic>[],
        'meta': <String, dynamic>{},
      });

      expect(widget.figure('revenue').raw, '4400.000');
      expect(widget.figure('revenue').currency, 'KWD');
      expect(widget.movement('revenue')?.raw, '10.0');
    });

    test('a panel names the engine the server chose, and nothing else', () {
      final rendered = RenderedDashboard.from(_fixture('dashboard-render'));
      final panels = rendered.widgets.where((w) => w.state == BuiltWidgetState.panel);

      expect(panels, isNotEmpty);

      for (final panel in panels) {
        expect(panel.source, isNotNull);
        // No route, no URL, no company: a stored layout cannot aim a reader anywhere.
        expect(panel.totals, isEmpty);
      }
    });

    test('the catalogue says which kinds this reader may actually use', () {
      final catalogue = DashboardCatalogue.from(_fixture('dashboard-catalogue'));

      expect(catalogue.kinds, isNotEmpty);
      expect(catalogue.templates, isNotEmpty);
      expect(catalogue.kind('kpi')?.isQuery, isTrue);
      expect(catalogue.kind('insights')?.isQuery, isFalse);

      // Every kind names itself in both languages, so a picker never has to.
      for (final kind in catalogue.kinds) {
        expect(kind.label, isNotEmpty);
        expect(kind.labelAr, isNotEmpty);
        expect(kind.about(true), isNotEmpty);
      }
    });
  });

  group('the screen', () {
    late AuthController auth;
    late FiltersController filters;
    late _DashboardsClient client;

    Future<void> start({String render = 'dashboard-render'}) async {
      SharedPreferences.setMockInitialValues({
        'premier.server_base': 'https://fixtures.test/api/v1',
        'premier.locale': 'ar',
      });

      client = _DashboardsClient(render: render);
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
          home: DashboardsScreen(auth: auth, filters: filters),
        ),
      );

      for (var i = 0; i < 14; i++) {
        await tester.pump(const Duration(milliseconds: 120));
      }
    }

    testWidgets('draws the dashboard the owner arranged', (tester) async {
      await start();
      await open(tester);

      expect(find.text('My dashboards'), findsOneWidget);
      expect(find.text('The whole business'), findsWidgets);

      // The answers the server sent, not figures this client worked out.
      expect(client.asked, contains('/dashboards/1/render'));
    });

    testWidgets('a widget closed to this reader is shown saying so', (tester) async {
      await start(render: 'dashboard-render-limited');
      await open(tester);

      expect(find.text('Closed to you'), findsWidgets);
      expect(find.textContaining('do not open'), findsWidgets);
      // And the page says how much of it is closed, rather than leaving it to be noticed.
      expect(find.textContaining('closed to you'), findsWidgets);
    });
  });
}
