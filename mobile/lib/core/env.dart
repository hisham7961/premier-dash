/// Where the app talks to, and how it was built.
///
/// The base URL **is** compiled in: [apiBaseUrl] below names one host and every build of this
/// app talks to it. This file used to say the opposite — "not compiled in with a default that
/// points at anything real", and that the owner enters the server once and it is stored on
/// the device — which stopped being true when the host was fixed. The first-run picker
/// (`ui/screens/setup_screen.dart`), `AuthController.setServer` and the
/// `premier.server_base` preference all still exist and are all unreachable from the shipped
/// app: `bootstrap()` attaches [apiBaseUrl] before anything can ask, so `AuthStage.needsServer`
/// is never entered. Whether the dead path is removed or the host moves to a
/// `--dart-define` is the owner's call; see FLT-006. Until then this says what the code does.
library;

class Env {
  const Env._();

  /// The API contract this build was compiled against.
  ///
  /// The backend serves `premier.api.contract` and refuses a build older than the oldest it
  /// still supports, with 426. That refusal is the point: an old build does not crash on a
  /// renamed field, it draws a dash where a figure belongs, and a dashboard that looks right
  /// and is wrong is the worst thing this app can do. Bump this and the backend together.
  static const int contract = 1;

  /// Optional build-time default. Empty means "ask on first launch".
  // static const String compiledApiBase = String.fromEnvironment('PREMIER_API_BASE');
  /// Fixed API server for this application.

  static const String apiBaseUrl = 'https://premiercare.work';

  /// Shown in Settings so a tester can say which build they are holding.
  static const String buildFlavour = String.fromEnvironment(
    'PREMIER_FLAVOUR',
    defaultValue: 'development',
  );

  /// The app only ever speaks HTTPS to anything but a loopback address used while developing.
  static bool isAcceptableBase(String raw) {
    final uri = Uri.tryParse(raw.trim());
    if (uri == null || !uri.hasScheme || uri.host.isEmpty) return false;
    if (uri.scheme == 'https') return true;
    if (uri.scheme != 'http') return false;
    const local = {'localhost', '127.0.0.1', '10.0.2.2', '::1'};
    return local.contains(uri.host);
  }
}
