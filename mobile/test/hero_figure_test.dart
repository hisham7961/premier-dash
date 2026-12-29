/// The one figure the owner opens the app to see, and how it is spelled.
///
/// The design system states two rules about it by name: "The currency code follows the
/// amount, in both languages — 463,332.392 KWD, never KWD 463,332.392", because that is what
/// `Figures::money()` writes on the server and a client that leads with the code disagrees
/// with its own API; and "Never a Row, and never neighbouring spans, for the parts of a
/// figure."
///
/// The hero broke both. It drew the code as a sibling `Text` before a `MoneyText` called with
/// no currency at all, so the headline figure's code led the amount, and — being a Row — it
/// changed physical side between the two languages: measured at x=205 in English and x=548 in
/// Arabic. `MoneyText` builds the amount, its code and any per-cent sign as one isolated run,
/// which is the whole reason it exists.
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
import 'package:premier_dashboard/ui/kit/kit.dart' show Block, LeadTile, StateLine;
import 'package:premier_dashboard/ui/screens/dashboard_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fonts.dart';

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

class _Client extends http.BaseClient {
  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final path = request.url.path.replaceFirst('/api/v1', '');
    final name = switch (path) {
      '/auth/me' => 'me',
      '/companies' => 'companies',
      '/dashboard' => 'dashboard',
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
  setUpAll(loadTestFonts);

  late AuthController auth;
  late FiltersController filters;

  setUp(() async {
    SharedPreferences.setMockInitialValues({
      'premier.server_base': 'https://fixtures.test/api/v1',
      'premier.locale': 'en',
    });

    auth = AuthController(store: _FakeStore(), httpClient: _Client());
    filters = FiltersController();
    await auth.bootstrap(biometricRequired: false);
  });

  Future<void> open(WidgetTester tester, String locale) async {
    tester.view.physicalSize = const Size(390, 2400);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      MaterialApp(
        theme: withTestFont(AppTheme.light()),
        locale: Locale(locale),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        home: DashboardScreen(auth: auth, filters: filters),
      ),
    );

    for (var i = 0; i < 14; i++) {
      await tester.pump(const Duration(milliseconds: 120));
    }
  }

  for (final locale in ['en', 'ar']) {
    testWidgets('in $locale the hero currency code is part of the figure, not beside it', (
      tester,
    ) async {
      await open(tester, locale);

      // The discriminator, inside the tile that leads the page only. A standalone `Text('KWD')` there
      // exists only if the code is a sibling widget; when it is a span of the figure's own
      // run there is no such widget to find. (Elsewhere on the screen a bare code is a
      // label of its own, which is a different thing.)
      expect(find.textContaining('655,821.422'), findsWidgets);
      final hero = find.ancestor(
        of: find.textContaining('655,821.422').first,
        matching: find.byType(LeadTile),
      );
      expect(hero, findsWidgets);
      expect(
        find.descendant(of: hero.first, matching: find.text('KWD')),
        findsNothing,
        reason: 'the code is a span of the figure, never a widget beside it',
      );

      final figure = tester
          .widgetList<Text>(find.textContaining('655,821.422'))
          .map((t) => t.data ?? t.textSpan?.toPlainText() ?? '')
          .firstWhere((text) => text.contains('655,821.422'));

      expect(figure, contains('KWD'));
      expect(
        figure.indexOf('KWD'),
        greaterThan(figure.indexOf('655,821.422')),
        reason: 'the code follows the amount in both languages, as the server writes it',
      );
    });

    testWidgets('in $locale what is to be known stands under what leads, before the rest', (
      tester,
    ) async {
      await open(tester, locale);

      final line = tester.getRect(find.byType(StateLine));
      final lead = tester.getRect(find.byType(LeadTile).first);
      final next = tester.getRect(find.byType(Block).first);
      expect(line.top, greaterThanOrEqualTo(lead.bottom));
      expect(line.bottom, lessThanOrEqualTo(next.top));
    });

    testWidgets('in $locale the previous figure says what it is in', (tester) async {
      await open(tester, locale);

      // A comparison figure sat bare under a current figure that carried its code, on a
      // screen where the reader can override the reporting currency from the filter sheet.
      final previous = tester
          .widgetList<Text>(find.textContaining('603,660.770'))
          .map((t) => t.data ?? t.textSpan?.toPlainText() ?? '')
          .firstWhere((text) => text.contains('603,660.770'));

      expect(previous, contains('KWD'));
    });
  }
}
