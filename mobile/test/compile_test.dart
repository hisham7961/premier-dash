/// A compile guard that can fail, and the stage machine the root widget routes on.
///
/// The guard half: `flutter test` only builds the libraries a test imports, so without an
/// explicit import of every screen the front end never compiles most of them and only the
/// analyser is looking. This file used to import three of the thirty-nine and then assert
/// `RecordKind.values.length == 5` and `ShellScreen != null` — a class literal is never null,
/// so the only assertion with any content was the enum's length, and nothing here could
/// detect a screen that does not compile. Every screen is imported below.
///
/// The routing half, which is the part that found something: `_PremierAppState._home()` is a
/// switch over `AuthStage`, and every arm of it is a claim about which screen a reader in that
/// state sees. `AuthStage.needsServer` routed to `LoginScreen` rather than `SetupScreen` — a
/// stage nothing currently enters, which is exactly why nobody noticed, and exactly the kind
/// of arm that is wrong on the day something does enter it. So each stage is driven and the
/// screen it lands on is read off the tree.
library;

// Every screen is imported on purpose and most are never named below: the import *is* the
// assertion, because `flutter test` compiles only what a test imports. Without the ignore the
// analyser would ask for the imports to be deleted, which would delete the guard.
// ignore_for_file: unused_import

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/app.dart';
import 'package:premier_dashboard/core/secure_store.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/account_sync_screen.dart';
import 'package:premier_dashboard/ui/screens/analytics_screens.dart';
import 'package:premier_dashboard/ui/screens/ask_sheet.dart';
import 'package:premier_dashboard/ui/screens/assistant_files.dart';
import 'package:premier_dashboard/ui/screens/assistant_screen.dart';
import 'package:premier_dashboard/ui/screens/assistant_voice.dart';
import 'package:premier_dashboard/ui/screens/brands_screen.dart';
import 'package:premier_dashboard/ui/screens/budgets_screen.dart';
import 'package:premier_dashboard/ui/screens/cash_flow_screen.dart';
import 'package:premier_dashboard/ui/screens/comparison_screen.dart';
import 'package:premier_dashboard/ui/screens/concentration_screen.dart';
import 'package:premier_dashboard/ui/screens/customers_screen.dart';
import 'package:premier_dashboard/ui/screens/dashboard_screen.dart';
import 'package:premier_dashboard/ui/screens/dashboards_screen.dart';
import 'package:premier_dashboard/ui/screens/data_quality_screen.dart';
import 'package:premier_dashboard/ui/screens/odoo_accounts_screen.dart';
import 'package:premier_dashboard/ui/screens/decisions_screen.dart';
import 'package:premier_dashboard/ui/screens/definitions_screen.dart';
import 'package:premier_dashboard/ui/screens/explorer_screen.dart';
import 'package:premier_dashboard/ui/screens/exports_screen.dart';
import 'package:premier_dashboard/ui/screens/filter_sheet.dart';
import 'package:premier_dashboard/ui/screens/insights_screen.dart';
import 'package:premier_dashboard/ui/screens/list_screens.dart';
import 'package:premier_dashboard/ui/screens/lock_screen.dart';
import 'package:premier_dashboard/ui/screens/login_screen.dart';
import 'package:premier_dashboard/ui/screens/logistics_screens.dart';
import 'package:premier_dashboard/ui/screens/notifications_screen.dart';
import 'package:premier_dashboard/ui/screens/outlook_screen.dart';
import 'package:premier_dashboard/ui/screens/password_screen.dart';
import 'package:premier_dashboard/ui/screens/purchase_orders_screen.dart';
import 'package:premier_dashboard/ui/screens/record_detail_screens.dart';
import 'package:premier_dashboard/ui/screens/reorder_screen.dart';
import 'package:premier_dashboard/ui/screens/reports_screen.dart';
import 'package:premier_dashboard/ui/screens/search_screen.dart';
import 'package:premier_dashboard/ui/screens/settings_screen.dart';
import 'package:premier_dashboard/ui/screens/setup_screen.dart';
import 'package:premier_dashboard/ui/screens/shell_screen.dart';
import 'package:premier_dashboard/ui/screens/statistics_screen.dart';
import 'package:premier_dashboard/ui/screens/subscriptions_screen.dart';
import 'package:premier_dashboard/ui/screens/suppliers_screen.dart';
import 'package:premier_dashboard/ui/screens/targets_screen.dart';
import 'package:premier_dashboard/ui/screens/unreached_screen.dart';
import 'package:premier_dashboard/ui/screens/update_screen.dart';
import 'package:premier_dashboard/ui/screens/what_if_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Nothing is fetched here: every stage is set directly, because what is under test is the
/// routing and not how a stage is reached.
class _Store extends SecureStore {
  @override
  Future<String?> readToken() async => null;

  @override
  Future<void> writeToken(String token) async {}

  @override
  Future<void> clearToken() async {}

  @override
  Future<void> clearAll() async {}

  @override
  Future<String?> readDeviceId() async => 'fixture-device';

  @override
  Future<void> writeDeviceId(String id) async {}
}

class _Silent extends http.BaseClient {
  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async =>
      http.StreamedResponse(const Stream<List<int>>.empty(), 204, request: request);
}

void main() {
  test('every screen compiles', () {
    // The imports above are the assertion: a screen that does not compile fails this file
    // before a single test runs. The body only has to name something from the furthest of
    // them so the import cannot be removed as unused.
    expect(RecordKind.values, isNotEmpty);
    expect(const PremierApp(), isA<PremierApp>());
  });

  group('the root widget routes each stage to its own screen', () {
    /// Pumps the real root, then puts the auth controller into [stage] and returns the type
    /// of the screen that was drawn.
    Future<Type> screenFor(WidgetTester tester, AuthStage stage) async {
      SharedPreferences.setMockInitialValues({'premier.locale': 'en'});

      tester.view.physicalSize = const Size(390, 1600);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      final auth = AuthController(store: _Store(), httpClient: _Silent());
      final filters = FiltersController();
      final settings = SettingsController();
      addTearDown(auth.dispose);
      addTearDown(filters.dispose);
      addTearDown(settings.dispose);

      await tester.pumpWidget(
        MaterialApp(
          theme: AppTheme.light(),
          locale: const Locale('en'),
          supportedLocales: const [Locale('ar'), Locale('en')],
          localizationsDelegates: const [
            Strings.delegate,
            ...GlobalMaterialLocalizations.delegates,
            GlobalWidgetsLocalizations.delegate,
          ],
          home: ListenableBuilder(
            listenable: auth,
            builder: (context, _) =>
                homeFor(stage: auth.stage, auth: auth, filters: filters, settings: settings),
          ),
        ),
      );

      auth.stage = stage;
      auth.notifyListeners();
      for (var i = 0; i < 6; i++) {
        await tester.pump(const Duration(milliseconds: 60));
      }

      return tester.widget(find.byType(_expected[stage]!)).runtimeType;
    }

    for (final stage in AuthStage.values) {
      testWidgets('$stage', (tester) async {
        expect(
          _expected.containsKey(stage),
          isTrue,
          reason: 'a new AuthStage was added and this test does not say where it goes',
        );

        expect(await screenFor(tester, stage), _expected[stage]);
      });
    }
  });
}

/// Which screen each stage is supposed to draw.
///
/// `needsServer` is the one that was wrong: it drew `LoginScreen`, which is the screen for
/// a reader who has a server and no session — the opposite question.
final Map<AuthStage, Type> _expected = {
  AuthStage.starting: Splash,
  AuthStage.needsServer: SetupScreen,
  AuthStage.signedOut: LoginScreen,
  AuthStage.twoFactor: TwoFactorScreen,
  AuthStage.mustChangePassword: ForcePasswordScreen,
  AuthStage.locked: LockScreen,
  AuthStage.unreached: UnreachedScreen,
  AuthStage.ready: ShellScreen,
  AuthStage.contractMismatch: UpdateScreen,
};
