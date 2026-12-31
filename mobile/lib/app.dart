/// The root: locale, theme, and which screen the current state calls for.
library;

import 'dart:async';

import 'package:cupertino_ui/cupertino_ui.dart';
// The Material and Cupertino localizations moved into their own packages; only the widgets
// layer's own delegate still lives in flutter_localizations, so the other two are hidden
// here to keep the names unambiguous.
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:intl/intl.dart' show DateFormat;
import 'package:material_ui/material_ui.dart';

import 'l10n/strings.dart';
import 'state/app_state.dart';
import 'theme/app_theme.dart';
import 'ui/kit/kit.dart' show HouseCurrent;
import 'ui/screens/door.dart';
import 'ui/screens/lock_screen.dart';
import 'ui/screens/login_screen.dart';
import 'ui/screens/password_screen.dart';
import 'ui/screens/setup_screen.dart';
import 'ui/screens/shell_screen.dart';
import 'ui/screens/unreached_screen.dart';
import 'ui/screens/update_screen.dart';
import 'ui/widgets/reading.dart';

class PremierApp extends StatefulWidget {
  const PremierApp({super.key});

  @override
  State<PremierApp> createState() => _PremierAppState();
}

class _PremierAppState extends State<PremierApp> with WidgetsBindingObserver {
  final _auth = AuthController();
  final _filters = FiltersController();
  final _settings = SettingsController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    // The digits of a date picker are the ones every figure of the app is written in.
    DateFormat.useNativeDigitsByDefaultFor('ar', false);
    // The scope the figures are read under belongs to the reader, not to the handset. One
    // FiltersController lives for the life of the app, so without this a second reader on a
    // shared phone inherited the first one's company, currency and period. The auth
    // controller owns the end of a session; what the end of a session means for the filters
    // is wired here, where both exist.
    _auth.onSessionEnded = _filters.reset;
    _auth.companiesInScope = () => _filters.companyIds;
    _auth.companiesOnShow = () => _filters.companiesOnShow;
    _start();
  }

  /// The one await the whole app hangs on, so it is the one that may not be left open.
  ///
  /// `AuthStage.starting` draws a bare spinner and nothing moves it but this method. It used
  /// to await `bootstrap()` with no catch at all, so anything that escaped the auth
  /// controller — a malformed answer, an unreadable preferences file, the `StateError`
  /// `bootstrap` itself throws for a bad base URL — left the splash screen as the app's
  /// final state, with no error, no sign-in button and nothing on screen to diagnose.
  ///
  /// The layers below this now honour their own contracts; this is the backstop that makes
  /// the splash non-terminal whatever any of them does, which is a property worth stating
  /// once in the place where it can be guaranteed.
  Future<void> _start() async {
    try {
      await _settings.load();
      _auth.setApiLocale(_settings.locale.languageCode);
      await _auth.bootstrap(biometricRequired: _settings.biometricLock);
    } catch (cause) {
      debugPrint('Start-up failed: $cause');
      _auth.failToStart();
    }
  }

  /// Leaving the app re-arms the lock, so coming back asks again. Without this the switch
  /// would only ever be honoured at a cold start, which is not what "require Face ID" means.
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.paused && _settings.biometricLock) {
      _auth.lock();
    }
    if (state == AppLifecycleState.resumed) unawaited(_auth.lookedAtAgain());
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _auth.dispose();
    _filters.dispose();
    _settings.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: Listenable.merge([_auth, _settings]),
      builder: (context, _) => MaterialApp(
        title: 'Premier Dashboard',
        debugShowCheckedModeBanner: false,
        // The API layer raises the re-authentication prompt from underneath whatever screen
        // provoked the request, so it needs a navigator it was not handed a context for.
        // `AuthController` owns the key because it is the thing that calls for the sheet.
        navigatorKey: _auth.navigatorKey,
        scaffoldMessengerKey: _auth.messengerKey,
        theme: AppTheme.light(),
        darkTheme: AppTheme.dark(),
        themeMode: _settings.themeMode,
        locale: _settings.locale,
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          GlobalMaterialLocalizations.delegate,
          GlobalWidgetsLocalizations.delegate,
          GlobalCupertinoLocalizations.delegate,
        ],
        // Above every page, so that whatever loads under it knows whose records are being read.
        builder: (context, page) =>
            ReadingScope(auth: _auth, filters: _filters, child: page ?? const SizedBox.shrink()),
        home: homeFor(stage: _auth.stage, auth: _auth, filters: _filters, settings: _settings),
      ),
    );
  }
}

/// Which screen a reader in [stage] is shown.
///
/// A top-level function rather than a method on the state, so a test can drive every stage
/// and read off the screen it lands on. It was a private method, and one of its arms was
/// wrong: `AuthStage.needsServer` drew `LoginScreen` — the screen for a reader who has a
/// server and no session, which is the opposite question — and nothing could see it, because
/// the file named `compile_test.dart` asserted that a class literal was not null.
Widget homeFor({
  required AuthStage stage,
  required AuthController auth,
  required FiltersController filters,
  required SettingsController settings,
}) => switch (stage) {
  AuthStage.starting => const Splash(),
  // Nothing enters this stage in the shipped app — `bootstrap()` attaches the compiled-in
  // host before the first frame — but a stage whose arm sends the reader to another screen
  // is a defect waiting for the day something does enter it.
  AuthStage.needsServer => SetupScreen(auth: auth),
  AuthStage.signedOut => LoginScreen(auth: auth, settings: settings),
  AuthStage.twoFactor => TwoFactorScreen(auth: auth),
  AuthStage.mustChangePassword => ForcePasswordScreen(auth: auth),
  AuthStage.locked => LockScreen(auth: auth),
  AuthStage.unreached => UnreachedScreen(auth: auth),
  AuthStage.ready => ShellScreen(auth: auth, filters: filters, settings: settings),
  AuthStage.contractMismatch => UpdateScreen(auth: auth),
};

/// The splash: the letter of the house and a sign that it is under way, shown while `AuthStage.starting` holds.
///
/// Public so that the stage sweep in `test/compile_test.dart` can name it. It is the one
/// screen with no way out of itself, which is why `_PremierAppState._start()` carries a
/// terminal catch — see FLT-001.
class Splash extends StatelessWidget {
  const Splash({super.key});

  @override
  Widget build(BuildContext context) => const DoorGround(
    child: Stack(
      children: [
        Positioned.fill(
          child: HouseCurrent(aside: 0, beneath: EdgeInsetsDirectional.only(top: 130)),
        ),
        Align(
          alignment: Alignment(0, -0.88),
          child: SafeArea(bottom: false, child: CircularProgressIndicator.adaptive()),
        ),
      ],
    ),
  );
}
