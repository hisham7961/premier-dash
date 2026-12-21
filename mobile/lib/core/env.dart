/// Where the app talks to, and how it was built.
///
/// The base URL is still compiled in — [apiBaseUrl] names one host and every build of this app
/// talks to it — but **the host is no longer written in this repository**. It arrives through
/// `--dart-define=PREMIER_API_BASE=...` at build time, and the default is a reserved
/// documentation domain that nobody can register. That is the owner's privacy decision applied
/// to the one identifier in this app that was a real production endpoint in a public
/// repository; the release command that supplies it is in `docs/RELEASE.md`, and a build that
/// forgets it reaches a host that does not exist rather than somebody's server.
///
/// The default is a *valid* URL on purpose. `bootstrap()` throws on one that is not, and every
/// test in this suite goes through `bootstrap()` — so an empty default would turn the privacy
/// change into a suite that cannot run, which is the kind of trade nobody should have to make.
/// `example.com` is reserved by IANA for documentation, so it names nothing and reaches nothing.
///
/// The first-run picker (`ui/screens/setup_screen.dart`), `AuthController.setServer` and the
/// `premier.server_base` preference all still exist and are all unreachable from the shipped
/// app: `bootstrap()` attaches [apiBaseUrl] before anything can ask, so `AuthStage.needsServer`
/// is never entered. Whether that dead path is removed or revived is still the owner's call and
/// still FLT-006 — this change does not decide it, because reviving it would mean an empty
/// default and the suite above.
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

  /// The API server this build talks to.
  ///
  /// Supplied at build time. The default names no real host: see this library's own docblock for
  /// why it is a valid URL rather than an empty string, and `docs/RELEASE.md` for the command a
  /// release build uses.
  static const String apiBaseUrl = String.fromEnvironment(
    'PREMIER_API_BASE',
    defaultValue: 'https://app.example.com',
  );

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
