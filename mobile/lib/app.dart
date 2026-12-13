/// The root: locale, theme, and which screen the current state calls for.
library;

import 'package:cupertino_ui/cupertino_ui.dart';
// The Material and Cupertino localizations moved into their own packages; only the widgets
// layer's own delegate still lives in flutter_localizations, so the other two are hidden
// here to keep the names unambiguous.
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:material_ui/material_ui.dart';

import 'l10n/strings.dart';
import 'state/app_state.dart';
import 'theme/app_theme.dart';
import 'ui/screens/lock_screen.dart';
import 'ui/screens/login_screen.dart';
import 'ui/screens/password_screen.dart';
import 'ui/screens/setup_screen.dart';
import 'ui/screens/shell_screen.dart';
import 'ui/screens/update_screen.dart';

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
    _start();
  }

  Future<void> _start() async {
    await _settings.load();
    _auth.setApiLocale(_settings.locale.languageCode);
    await _auth.bootstrap(biometricRequired: _settings.biometricLock);
  }

  /// Leaving the app re-arms the lock, so coming back asks again. Without this the switch
  /// would only ever be honoured at a cold start, which is not what "require Face ID" means.
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.paused && _settings.biometricLock) {
      _auth.lock();
    }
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
        home: _home(),
      ),
    );
  }

  Widget _home() => switch (_auth.stage) {
    AuthStage.starting => const _Splash(),
    AuthStage.needsServer => SetupScreen(auth: _auth),
    AuthStage.signedOut => LoginScreen(auth: _auth),
    AuthStage.twoFactor => TwoFactorScreen(auth: _auth),
    AuthStage.mustChangePassword => ForcePasswordScreen(auth: _auth),
    AuthStage.locked => LockScreen(auth: _auth),
    AuthStage.ready => ShellScreen(auth: _auth, filters: _filters, settings: _settings),
    AuthStage.contractMismatch => UpdateScreen(auth: _auth),
  };
}

class _Splash extends StatelessWidget {
  const _Splash();

  @override
  Widget build(BuildContext context) =>
      const Scaffold(body: Center(child: CircularProgressIndicator.adaptive()));
}
