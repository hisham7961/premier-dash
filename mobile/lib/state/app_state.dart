/// The app's shared state: who is signed in, what is being asked for, and how it looks.
///
/// Plain ChangeNotifiers rather than a state-management package. There are three of them and
/// they outlive no screen; a dependency would buy nothing here but another thing to upgrade.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import '../core/api_client.dart';
import '../core/formats.dart';
import '../core/env.dart';
import '../core/secure_store.dart';
import '../platform/fault_reporter.dart';
import '../data/downloads.dart';
import '../data/open_questions.dart';
import '../data/repositories.dart';
import '../l10n/strings.dart';
import '../models/records.dart';
import '../ui/screens/reauth_sheet.dart';
import 'legal_scope.dart';
import 'enterprise_view.dart';
import 'strategy_view.dart';
import 'workforce_view.dart';
import 'terminology.dart';

enum AuthStage {
  starting,
  needsServer,
  signedOut,
  twoFactor,
  mustChangePassword,
  locked,
  ready,

  /// The server did not answer, and there is a session that it may still know.
  unreached,

  /// This build and the server disagree on the shape of a response. Nothing is shown but the
  /// reason, because every figure past this point would be a guess.
  contractMismatch,
}

class AuthController extends ChangeNotifier {
  /// `httpClient` exists for the screenshot harness and for tests: it is handed to every
  /// [ApiClient] this controller builds, so a screen can be rendered against recorded
  /// answers instead of a server. Production passes nothing and gets a real client.
  AuthController({SecureStore? store, http.Client? httpClient, DirectoryLookup? downloadDirectory})
    : _store = store ?? SecureStore(),
      // ignore: prefer_initializing_formals — kept named for symmetry with `store`.
      _httpClient = httpClient,
      // ignore: prefer_initializing_formals — and with it.
      _downloadDirectory = downloadDirectory;

  final SecureStore _store;
  final http.Client? _httpClient;

  /// Where downloaded exports live. Production passes nothing and gets the app's own cache
  /// directory; a test passes a temporary one so that the teardown below can be observed
  /// rather than taken on trust.
  final DirectoryLookup? _downloadDirectory;

  /// The navigator every screen in this app is pushed onto.
  ///
  /// Held here rather than in `PremierApp`'s state because the thing that needs it is not a
  /// screen: [confirmIdentity] is called from inside the API layer, underneath whatever
  /// screen provoked the request, and it has to put a sheet up without being handed a
  /// `BuildContext` by its caller. A request may equally be in flight from a background
  /// refresh with no screen of its own at all.
  final GlobalKey<NavigatorState> navigatorKey = GlobalKey<NavigatorState>();

  /// Where the app speaks from when it is the API layer that has something to say, for the same
  /// reason.
  final GlobalKey<ScaffoldMessengerState> messengerKey = GlobalKey<ScaffoldMessengerState>();

  /// How the password prompt is raised. Replaced in tests, which have no navigator and no
  /// sheet to drive: a test sets this to a function that answers straight away, and so can
  /// assert what the retry does without rendering anything.
  ///
  /// Production leaves it null and gets [showReauthSheet].
  Future<bool> Function({
    required bool twoFactorEnabled,
    int? windowMinutes,
    required Future<Map<String, dynamic>> Function({
      required String password,
      String? code,
      String? recoveryCode,
    })
    confirm,
  })?
  reauthPrompt;

  /// The prompt currently up, so two requests tripping the window at once share one.
  ///
  /// Two screens refreshing together, or a save and the list behind it, both reach
  /// [confirmIdentity] before either has an answer. Without this the second would stack a
  /// second sheet on top of the first — on a handset, hidden behind it — and the reader
  /// would confirm, watch one request succeed, and be asked again for no visible reason.
  /// The web client coalesces for the same reason; this is the same promise, kept with a
  /// future rather than with a chain of resolvers.
  Future<bool>? _pendingReauth;

  /// What a policy of this platform had to say about something it let through: a sentence or two,
  /// so it stays for as long as that takes to read. A second one waits its turn.
  void _sayWhatAPolicySaid(String message) => messengerKey.currentState?.showSnackBar(
    SnackBar(content: Text(message), duration: const Duration(seconds: 10), showCloseIcon: true),
  );

  /// Called when a session ends, however it ends.
  ///
  /// The app wires this to `FiltersController.reset`. It is a callback rather than a
  /// reference because the scope is not this controller's business: a company selection, a
  /// reporting currency and a period are what the figures are read *under*, and the reader
  /// they belonged to has gone. Without it the next reader on a shared handset opened the
  /// app already narrowed to a company and a currency they never picked, and read their own
  /// figures through somebody else's lens.
  void Function()? onSessionEnded;

  /// The companies the reader is looking at, wired by the app to the filters for the same reason.
  Iterable<int> Function()? companiesInScope;

  /// The same, once for each way a company is on the screen: what somebody was given for named
  /// companies only is judged by it. Wired by the app as well.
  List<Set<int>> Function()? companiesOnShow;

  Future<SessionUser> _whoIsSignedIn() =>
      auth.me(onShow: () => companiesOnShow?.call() ?? const []);

  /// The preferences that belong to the handset and outlive every session: how it looks,
  /// what language it is in, whether it asks for a fingerprint, and which server it talks
  /// to. Everything else this app writes to SharedPreferences belongs to the reader who set
  /// it and goes when their session does.
  ///
  /// An allow-list, not a deny-list, and that is the point: nothing in the code said which
  /// set a key belonged to, so a ranking panel's saved question (`premier.sales.ranking`)
  /// outlived a sign-out by omission rather than by decision. A new session-scoped key is
  /// now cleared without anyone having to remember to add it here.
  static const handsetPreferenceKeys = <String>{
    'premier.theme',
    'premier.locale',
    'premier.biometric',
    'premier.server_base',
  };

  /// How much waits for this reader in the Legal & Compliance Center, for its one entry in the menu.
  ///
  /// Beside the session and not in it, so that a page which has just counted can say so without the
  /// whole app being drawn again.
  final ValueNotifier<int?> legalWaiting = ValueNotifier(null);
  DateTime _waitingHeardAt = DateTime.now();

  /// The lists of what waits are told how much it is, so the menu takes it from them.
  void heardWaiting(int? count) {
    if (count == null) return;
    legalWaiting.value = count;
    _waitingHeardAt = DateTime.now();
  }

  /// A phone lies for hours with the app open, and the number grows old. It is asked for again as
  /// the menu that shows it is opened, four times an hour at most.
  Future<void> recountWaiting() async {
    if (!(user?.opens('legal.overview') ?? false)) return;
    if (DateTime.now().difference(_waitingHeardAt) < const Duration(minutes: 15)) return;
    _waitingHeardAt = DateTime.now();

    try {
      await reread();
    } catch (_) {
      // The older number stands. The next page to ask for anything says what is wrong.
    }
  }

  AuthStage stage = AuthStage.starting;
  SessionUser? user;
  String? serverBase;
  String? _twoFactorChallenge;
  String? lastError;

  /// Which of the fields that were sent [lastError] is about, where the server said so.
  String? lastErrorAt;
  bool busy = false;

  /// Set when the server refused this build, or this build out-ran the server. Holds the
  /// error so the screen can say which way round it is, and both version numbers.
  ApiException? contractError;

  /// The language the reader is looking at. Held here because the client is rebuilt
  /// whenever the server address changes, and the preference has to survive that.
  String apiLocale = 'ar';

  void setApiLocale(String code) {
    apiLocale = code;
    _api?.locale = code;
  }

  ApiClient? _api;

  /// Reports faults to this platform's own store, which the dashboard's error explorer reads.
  ///
  /// Nullable until the client exists, because it posts through that client: a reporter with its
  /// own unauthenticated client would be one whose every report is refused.
  FaultReporter? faults;
  ApiClient get api {
    final client = _api;
    if (client == null) throw StateError('No server configured');
    return client;
  }

  AuthRepository get auth => AuthRepository(api);
  AnalyticsRepository get analytics => AnalyticsRepository(api);
  RecordsRepository get records => RecordsRepository(api);
  IntelligenceRepository get intelligence => IntelligenceRepository(api);
  AssistantRepository get assistant => AssistantRepository(api);

  /// What was asked of it and not yet seen answered. It goes with the session.
  final openQuestions = OpenQuestions();
  NotificationsRepository get notifications => NotificationsRepository(api);
  ExportsRepository get exports => ExportsRepository(api);
  ReportsRepository get reports => ReportsRepository(api);
  SubscriptionsRepository get subscriptions => SubscriptionsRepository(api);
  PlanningRepository get planning => PlanningRepository(api);
  TargetsRepository get targets => TargetsRepository(api);

  BrandsRepository get brands => BrandsRepository(api);
  DashboardsRepository get dashboards => DashboardsRepository(api);
  Downloads get downloads => Downloads(api, directory: _downloadDirectory);

  /// What this business calls an order, a customer and a product — V3 §15.
  ///
  /// Carried here because every screen already receives this controller and the words are
  /// useless without the server it points at. It is loaded once, by the shell, and failure is
  /// not fatal: a screen that cannot read the profile keeps every default label, which is what
  /// every install showed before profiles existed.
  final TerminologyController terminology = TerminologyController();

  /// Fetch the business's own words, if a server is configured. Never throws.
  ///
  /// [companies] is the filter sheet's current selection. The server computes the profile from
  /// the companies in scope, so a request that names none is answered for whichever single
  /// company `ScopeSelection` fell back to — never for the set the reader is looking at. The
  /// shell passes its own selection and asks again when it moves.
  Future<void> loadTerminology({Set<int> companies = const {}}) async {
    if (_api == null) return;
    await terminology.load(_api!, companies: companies);
  }

  String? get twoFactorChallenge => _twoFactorChallenge;

  /// Decides the first screen: server, sign-in, biometric lock or the dashboard.

  Future<void> bootstrap({required bool biometricRequired}) async {
    // Use the fixed server URL configured in env.dart.
    final base = Env.apiBaseUrl.trim().replaceAll(RegExp(r'/+$'), '');

    if (!Env.isAcceptableBase(base)) {
      throw StateError('Invalid API base URL: $base');
    }

    // Add the API prefix only when it is not already present.
    final withPath = base.endsWith('/api/v1') ? base : '$base/api/v1';

    // Initialize the API client before displaying the login screen.
    _attach(withPath);

    // Check for an existing session.
    final token = await _store.readToken();

    if (token == null || token.isEmpty) {
      stage = AuthStage.signedOut;
      notifyListeners();
      return;
    }

    // Preserve biometric authentication.
    if (biometricRequired) {
      stage = AuthStage.locked;
      notifyListeners();
      return;
    }

    // Restore the existing session.
    await refreshSession();
  }

  /// Confirms the stored token still works and loads the person behind it.
  Future<void> refreshSession() async {
    try {
      final me = await _whoIsSignedIn();
      user = me.under(user?.engagedBy);
      legalWaiting.value = me.legalWaiting;
      _waitingHeardAt = _readAt = DateTime.now();
      stage = me.mustChangePassword ? AuthStage.mustChangePassword : AuthStage.ready;
    } on ApiException catch (error) {
      if (error.isContractMismatch) {
        // The client already switched to the mismatch screen on its way out. Falling through
        // to the branches below would overwrite that with "signed out", which is both wrong
        // and an invitation to sign in again on a build that cannot read the answer.
        contractError = error;
        stage = AuthStage.contractMismatch;
      } else if (error.isUnauthenticated) {
        // A session that ran out is a session that ended, and ends the same way a deliberate
        // sign-out does — the exports, the business words, the scope and the view
        // preferences. The client has ended it by now, unless another one was opened since.
        if (user != null) return;
        await _endSession();
        stage = AuthStage.signedOut;
        // Without this the login screen shows nothing at all, and the owner is left to guess
        // why they are looking at it again.
        lastError = 'expired';
      } else if (error.isOffline) {
        // Offline with a token is not signed out. Staying on the dashboard with whatever is
        // cached is right; pushing someone to a login screen they cannot complete is not.
        stage = _whereItStands;
        lastError = 'offline';
      } else if (error.isUnreadable) {
        // The server answered, and the answer was not one this build could read. Saying
        // "could not answer just now" would send the owner to retry something that will
        // fail identically; this is the one state where the honest sentence names the
        // answer rather than the connection.
        stage = AuthStage.signedOut;
        lastError = 'malformed';
      } else {
        // A 500 or a 503 here used to put the server's own message into `lastError`, which
        // the login screen did not recognise and therefore rendered as "those details were
        // not accepted" — blaming the owner for the server being down.
        stage = error.status >= 500 || error.status == 429 ? _whereItStands : AuthStage.signedOut;
        lastError = 'unavailable';
      }
    } catch (cause) {
      // The terminal catch, and the reason the splash can no longer be terminal. The API
      // layer now enforces its own contract, but this method also runs model constructors,
      // the secure store and the download directory, and none of those promises to fail as
      // an `ApiException`. Whatever happens, this ends on a screen with a sentence on it.
      debugPrint('refreshSession failed outside the API contract: $cause');
      stage = AuthStage.signedOut;
      lastError = 'malformed';
    }
    notifyListeners();
  }

  /// Where a reader is while the server says nothing about their session.
  AuthStage get _whereItStands => switch (user) {
    null => AuthStage.unreached,
    final reader => reader.mustChangePassword ? AuthStage.mustChangePassword : AuthStage.ready,
  };

  /// Somebody would sooner sign in than wait for the server to know them.
  Future<void> signInAgain() async {
    await _endSession();
    lastError = null;
    stage = AuthStage.signedOut;
    notifyListeners();
  }

  /// Whether a page is theirs by its id, for one company at least, and turned on.
  bool opensPage(String id) => user?.opens(id) ?? false;

  /// Whether a page is theirs on one record: a row that leads to a record asks this, and is a line of
  /// text where it is not.
  bool opensRecord(String page, int id) => user?.opensRecord(page, id) ?? false;

  /// Whoever is signed in works for somebody else and was let in by an engagement.
  bool get fromOutside => user?.fromOutside ?? false;

  /// An adviser from outside turns to another business that engaged them.
  void workFor(int entity) {
    user = user?.under(entity);
    notifyListeners();
  }

  /// When it was last heard what this reader may open.
  DateTime _readAt = DateTime.now();

  /// The reading of who this is that is under way, if any.
  Future<void>? _rereading;

  /// Asks again who this is and what they may open: after another company was chosen, when the app is
  /// looked at again, and whenever an answer says that the rights it was given under are not those this
  /// app holds. What an adviser is engaged for is part of it: the engagement they are at work under stays
  /// the one, ended or not, so that the page can say that it ended.
  ///
  /// What is asked for together is answered by one reading.
  Future<void> reread() => _rereading ??= () async {
    final before = user;
    final me = await _whoIsSignedIn();
    // Whoever signed out meanwhile is not brought back by an answer that was on its way.
    if (before == null || user?.id != me.id) return;
    _readAt = DateTime.now();
    heardWaiting(me.legalWaiting);
    user = me.under(user?.engagedBy);
    notifyListeners();
  }().whenComplete(() => _rereading = null);

  /// An answer came under these rights. Returns whether they were not the ones this app held.
  Future<bool> _hearAuthority(String mark) async {
    final held = user?.authority;
    if (held == null || held == mark) return false;

    await reread();

    return true;
  }

  /// After this long out of sight the menus are not believed without asking.
  static const awayForLong = Duration(minutes: 5);

  /// The app came to the front, [at] this moment.
  Future<void> lookedAtAgain({DateTime? at}) async {
    if (user == null || stage != AuthStage.ready) return;
    if ((at ?? DateTime.now()).difference(_readAt) < awayForLong) return;

    try {
      await reread();
    } catch (_) {
      // The menus stand as they were, and the next page to ask for anything says what is wrong.
    }
  }

  /// Another company was chosen. What is held for named companies only is judged by it.
  Future<void> choseCompanies() async {
    if (user == null || fromOutside) return;

    try {
      await reread();
    } catch (_) {
      // As above.
    }
  }

  /// Which parts of the center are on comes with who is signed in, and is asked again once somebody
  /// turned one on or off.
  Future<void> renewParts() => reread();

  /// Reading them can be refused too, and must not wait for its own end: no page would ever be told.
  Future<void> _hearOfARefusal(String path) async {
    if (!fromOutside || path == '/auth/me') return;

    try {
      await reread();
    } catch (_) {
      // What they were engaged for stands as it was, and the page says that it was refused.
    }
  }

  /// Start-up did not finish, for a reason no screen below could name.
  ///
  /// Called by the root's own terminal catch. `AuthStage.starting` is the only stage with no
  /// way out of itself, so something has to move it; signed-out with a sentence on it is the
  /// honest end, because whatever failed, nothing has been confirmed about this session.
  void failToStart() {
    stage = AuthStage.signedOut;
    lastError ??= 'malformed';
    busy = false;
    notifyListeners();
  }

  /// After the owner has installed a newer build, or the server has caught up. Nothing is
  /// cleared: the stored token is still good, so this simply asks the server again.
  Future<void> retryAfterUpdate() async {
    contractError = null;
    stage = AuthStage.starting;
    notifyListeners();
    await refreshSession();
  }

  Future<bool> setServer(String base) async {
    final trimmed = base.trim().replaceAll(RegExp(r'/+$'), '');
    if (!Env.isAcceptableBase(trimmed)) return false;

    final withPath = trimmed.endsWith('/api/v1') ? trimmed : '$trimmed/api/v1';
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('premier.server_base', withPath);
    _attach(withPath);
    stage = AuthStage.signedOut;
    notifyListeners();
    return true;
  }

  void _attach(String base) {
    _api?.close();
    serverBase = base;

    /*
     * `late final`, so the handler below can name the client it belongs to.
     *
     * The first version handed `confirmIdentity` the method reference and let it resolve
     * `api` when it fired. That reads a getter which throws `StateError('No server
     * configured')` when `_api` is null — and `confirmIdentity` is called from *inside* the
     * API layer, whose whole contract is that it throws `ApiException` and nothing else. A
     * `setServer` between the refusal and the prompt was enough to put a bare StateError
     * through every `on ApiException` in the app.
     *
     * Naming the client also makes the confirmation go to the client that was refused, which
     * is the correct one: the window is stamped against *this device's token* on the server,
     * so confirming through some other client would open a window the refused request is not
     * inside.
     */
    late final ApiClient client;
    client = ApiClient(
      baseUrl: base,
      readToken: _store.readToken,
      inner: _httpClient,
      onUnauthenticated: () {
        // The session this reader's words, exports, scope and saved views were made under is
        // gone with the token. Same teardown as a deliberate sign-out, and this is the hook
        // that fires most often: a token expiring mid-screen.
        unawaited(_endSession());
        stage = AuthStage.signedOut;
        lastError = 'expired';
        notifyListeners();
      },
      onContractMismatch: (error) {
        // Deliberately not signed out: the token is fine and the account is fine. Signing
        // out would invite the owner to sign in again on a build that cannot read the
        // answer. The token is left alone so an updated build finds the session intact.
        contractError = error;
        stage = AuthStage.contractMismatch;
        notifyListeners();
      },
      onReauthRequired: (refusal) => confirmIdentity(refusal, AuthRepository(client)),
      onForbidden: _hearOfARefusal,
      onAuthority: _hearAuthority,
      onAdvised: _sayWhatAPolicySaid,
    );
    client
      ..readCompanies = (() => companiesInScope?.call() ?? const [])
      ..readEngagement = () => user?.engagedBy;

    _api = client;
    client.locale = apiLocale;

    /*
     * The fault reporter, built from the same client so it carries the same token, base URL and
     * contract handling. Started here rather than in `main()` because it needs that client — and a
     * reporter posting through a second, unauthenticated client would be a reporter whose every
     * report is refused.
     *
     * `listen()` installs the framework handler, which replaces nothing: whatever Flutter would
     * have done with the error, it still does.
     */
    faults = FaultReporter(client)..listen();
  }

  Future<void> signIn({
    required String email,
    required String password,
    required String deviceName,
  }) async {
    busy = true;
    lastError = null;
    notifyListeners();

    try {
      final body = await auth.signIn(email: email, password: password, deviceName: deviceName);
      final data = (body['data'] as Map?)?.cast<String, dynamic>() ?? body;

      // `challenge_token` is what the server sends. Reading `challenge` made this the
      // string "null", so two-factor sign-in could never complete.
      if (data['two_factor_required'] == true || data['challenge_token'] != null) {
        _twoFactorChallenge = '${data['challenge_token']}';
        stage = AuthStage.twoFactor;
      } else {
        await _store.writeToken('${data['token']}');
        await refreshSession();
      }
    } on ApiException catch (error) {
      lastError = _signInErrorFor(error);
    } finally {
      busy = false;
      notifyListeners();
    }
  }

  Future<void> submitTwoFactor({String? code, String? recoveryCode}) async {
    final challenge = _twoFactorChallenge;
    if (challenge == null) return;

    busy = true;
    lastError = null;
    notifyListeners();

    try {
      final body = await auth.twoFactor(
        challenge: challenge,
        code: code,
        recoveryCode: recoveryCode,
      );
      final data = (body['data'] as Map?)?.cast<String, dynamic>() ?? body;
      await _store.writeToken('${data['token']}');
      _twoFactorChallenge = null;
      await refreshSession();
    } on ApiException catch (error) {
      // Wrong, used a moment ago, or an attempt that is over: the server says which, and each is
      // answered by doing something else.
      lastError = error.errors.values.firstOrNull?.firstOrNull ?? _signInErrorFor(error);
    } finally {
      busy = false;
      notifyListeners();
    }
  }

  /// Why sign-in failed, in the three ways the server distinguishes.
  ///
  /// 429 is the rate limiter; 423 is the account's own lockout, which carries a
  /// `locked_until` the server took the trouble to send and which both clients used to throw
  /// away — so a locked-out owner was told their password was wrong and kept retrying,
  /// extending the lockout. 401 on a deactivated account is `account_disabled`.
  String _signInErrorFor(ApiException error) {
    if (error.code == 'account_disabled') return 'disabled';
    // Somebody is letting this person back in, or says so. The screen offers what each of them needs.
    if (error.code == 'account_in_recovery') return 'inRecovery';

    // An answer this build could not read is not a judgement on what was typed either. The
    // button used to clear `busy` and notify without setting anything at all, so a tap did
    // nothing visible whatsoever.
    if (error.isUnreadable) return 'malformed';

    // Status 0 is this client's own code for "the request never reached the server" — a dead
    // connection or the 25-second timeout. Neither is a judgement on what was typed, and
    // telling someone their details were refused when nothing was sent sends them hunting
    // for a password that was never wrong.
    if (error.isOffline) return 'offline';

    return switch (error.status) {
      429 || 423 => 'locked',
      _ => 'failed',
    };
  }

  /// Leave the two-factor step without completing it.
  ///
  /// There was no way out before. `TwoFactorScreen` is the app's whole `home:`, so there is
  /// no AppBar, no route to pop and system back closes the app; its only non-submit control
  /// toggled the recovery field while labelled "Back to sign in". On a `disabled` or `locked`
  /// verdict the challenge is never cleared and verifying cannot succeed, so without this
  /// there was no exit at all — not a slow one, none.
  void cancelTwoFactor() {
    _twoFactorChallenge = null;
    lastError = null;
    stage = AuthStage.signedOut;
    notifyListeners();
  }

  void unlock() {
    stage = AuthStage.locked == stage ? AuthStage.starting : stage;
    notifyListeners();
    unawaited(refreshSession());
  }

  void lock() {
    if (stage == AuthStage.ready) {
      stage = AuthStage.locked;
      notifyListeners();
    }
  }

  Future<void> signOut({bool everywhere = false}) async {
    try {
      everywhere ? await auth.signOutEverywhere() : await auth.signOut();
    } on ApiException {
      // A token the server has already dropped still has to go from this device.
    }
    await _endSession(forgetDevice: true);
    stage = AuthStage.signedOut;
    notifyListeners();
  }

  /// Everything that belonged to the session that has just ended.
  ///
  /// Clears the re-authentication window, by asking for the password again.
  ///
  /// Handed to [ApiClient] as `onReauthRequired`. The server answers 403 `reauth_required`
  /// before an administrative act when this device's token has not been confirmed lately;
  /// this raises the prompt and reports whether the window reopened, and the client sends the
  /// one request that provoked it a second time.
  ///
  /// Three things it deliberately does not do. It does not end the session: the token is
  /// good, and signing out would take away the account the reader is in the middle of
  /// administering. It does not notify listeners: no screen's state changes, and rebuilding
  /// the tree underneath a modal sheet is how a half-finished form loses what was typed in
  /// it. It does not retry on its own: the retry belongs to the request, which is the only
  /// thing that knows what it was.
  ///
  /// Returns false, without a prompt, where there is no navigator to put one on — a
  /// background refresh at start-up, a test with no widget tree — because a `null` navigator
  /// would otherwise throw out of the API layer as a `client` failure and the screen would
  /// report "something went wrong" for a password that was never asked for.
  Future<bool> confirmIdentity(ApiException refusal, [AuthRepository? through]) {
    final strong = refusal.payload['strong'] == true;

    // One prompt at a time. The second caller waits on the first's answer rather than
    // stacking a sheet behind it; both then retry, which is correct — the window the first
    // confirmation opened covers the second request too. It does not cover an act that lets
    // somebody into an account, which is asked about after it.
    final pending = _pendingReauth;
    if (pending != null) {
      return strong ? pending.then((_) => confirmIdentity(refusal, through)) : pending;
    }

    final prompt = reauthPrompt ?? (strong ? _showStrongReauthSheet : _showReauthSheet);
    // The client that was refused, where the caller named one. `auth` only as a fallback,
    // for a direct call from a test or a screen.
    final repository = through ?? auth;

    final future = prompt(
      twoFactorEnabled: strong || (user?.twoFactorEnabled ?? false),
      windowMinutes: refusal.reauthWindowMinutes,
      confirm: strong
          ? ({required password, code, recoveryCode}) =>
                repository.reauthenticate(password: password, code: code, strong: true)
          : repository.reauthenticate,
    ).whenComplete(() => _pendingReauth = null);

    _pendingReauth = future;

    return future;
  }

  /// Until when a password and a code given for one act are still good. A little less than the server
  /// gives them, so that they do not run out on the way there.
  DateTime? _confirmedUntil;

  /// Does something that takes the password and a code from the authenticator for each time it is
  /// done, which is letting somebody else into an account.
  ///
  /// They are asked for before it is sent, because an attempt without them is turned away and stands
  /// on the audit trail as one. A confirmation that no act has used is good for the next try, so a
  /// form with something missing in it does not cost a second code.
  Future<T> strongly<T>(Future<T> Function() act) async {
    if (!(_confirmedUntil?.isAfter(DateTime.now()) ?? false)) {
      final asked = ApiException(
        status: 403,
        code: 'reauth_required',
        message: '',
        payload: const {'strong': true},
      );
      if (!await confirmIdentity(asked)) {
        throw ApiException(
          status: 403,
          code: 'not_confirmed',
          message: '',
          details: [
            (
              en: const Strings(Locale('en'))('reauth.notConfirmed'),
              ar: const Strings(Locale('ar'))('reauth.notConfirmed'),
            ),
          ],
        );
      }
      _confirmedUntil = DateTime.now().add(const Duration(minutes: 4, seconds: 30));
    }

    final answer = await act();
    _confirmedUntil = null;

    return answer;
  }

  /// The word a recovery goes on with on this phone after its link is used up, while it is good. See
  /// [SecureStore].
  Future<String?> keptRecovery() async {
    try {
      final kept = (await _store.readRecovery())?.split(' ');
      if (kept != null && DateTime.parse(kept.first).isAfter(DateTime.now())) return kept.last;
    } catch (_) {
      // A phone that keeps nothing asks for the link again.
    }

    return null;
  }

  Future<void> keepRecovery(String word, {required String until}) =>
      _store.writeRecovery('$until $word').catchError((_) {});

  Future<void> forgetRecovery() => _store.clearRecovery().catchError((_) {});

  Future<bool> _showReauthSheet({
    required bool twoFactorEnabled,
    int? windowMinutes,
    required Future<Map<String, dynamic>> Function({
      required String password,
      String? code,
      String? recoveryCode,
    })
    confirm,
    bool strong = false,
  }) async {
    final context = navigatorKey.currentContext;
    if (context == null || !context.mounted) return false;

    return showReauthSheet(
      context: context,
      confirm: confirm,
      twoFactorEnabled: twoFactorEnabled,
      windowMinutes: windowMinutes,
      strong: strong,
    );
  }

  Future<bool> _showStrongReauthSheet({
    required bool twoFactorEnabled,
    int? windowMinutes,
    required Future<Map<String, dynamic>> Function({
      required String password,
      String? code,
      String? recoveryCode,
    })
    confirm,
  }) => _showReauthSheet(twoFactorEnabled: twoFactorEnabled, confirm: confirm, strong: true);

  /// One method, because this was written out three times — here, in `refreshSession`'s 401
  /// branch and in the client's `onUnauthenticated` hook — and the three had drifted apart.
  /// Only this one cleared the downloaded exports, and the path that ends most sessions on a
  /// phone is not this one: it is the token quietly expiring in the background, which was the
  /// copy doing least. None of the three touched the filter scope or the view preferences at
  /// all.
  ///
  /// [forgetDevice] distinguishes a deliberate sign-out, which also drops this handset's
  /// device identity so the next sign-in registers afresh, from a session that simply ran
  /// out, where the device is still the same device.
  Future<void> _endSession({bool forgetDevice = false}) async {
    // Before whatever listens below, which would draw this reader's pages once more.
    openQuestions.clear();
    user = null;
    // What this business calls things: the words are a fact about what kind of business the
    // signed-out reader's company is, `load()` returns immediately while it reads `ready`,
    // and the next person holding the phone would have been shown them and never re-fetched
    // their own. Done first, and synchronously, so no frame is drawn with them still in
    // place.
    terminology.reset();
    _confirmedUntil = null;
    legalWaiting.value = null;
    onSessionEnded?.call();

    // Exports already on the handset go with the session. A downloaded file is a snapshot
    // of figures this person was entitled to at the time, and the next person holding the
    // phone may not be entitled to any of it.
    if (_api != null) {
      try {
        await downloads.clear();
      } on Exception {
        // Nothing was downloaded, or the directory is already gone.
      } on StateError {
        // No server configured: there is nothing to have downloaded.
      }
    }

    await _clearSessionPreferences();

    // Last, and unconditionally: whatever any of the stores above did, the token goes.
    forgetDevice ? await _store.clearAll() : await _store.clearToken();
  }

  /// Removes every preference that is not on [handsetPreferenceKeys].
  ///
  /// Guarded, like the exports above it. A teardown that throws part-way through is a
  /// teardown that leaves the token on the device, and the token is the part that matters
  /// most; a view preference that outlives one more session is untidy, not unsafe.
  Future<void> _clearSessionPreferences() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      for (final key in prefs.getKeys().toList()) {
        if (key.startsWith('premier.') && !handsetPreferenceKeys.contains(key)) {
          await prefs.remove(key);
        }
      }
    } on Exception catch (cause) {
      debugPrint('Session preferences were not cleared: $cause');
    }
  }

  Future<bool> changePassword({
    required String current,
    required String next,
    required String confirmation,
  }) async {
    busy = true;
    lastError = lastErrorAt = null;
    notifyListeners();
    try {
      await auth.changePassword(current: current, next: next, confirmation: confirmation);
      await refreshSession();
      return true;
    } on ApiException catch (error) {
      lastError = error.errors.values.firstOrNull?.firstOrNull ?? error.message;
      lastErrorAt = error.errors.keys.firstOrNull;
      return false;
    } finally {
      busy = false;
      notifyListeners();
    }
  }

  @override
  void dispose() {
    _api?.close();
    super.dispose();
  }
}

/// What to show a reader for a sign-in or session failure.
///
/// `lastError` carries two kinds of value: a sentinel this file chose, which has a sentence in
/// both dictionaries, and a message the server wrote, which does not. Three screens rendered
/// it and each did something different — two held byte-identical switches mapping anything
/// unrecognised to "those details were not accepted", and the third printed the value itself.
/// That third one is why a sentinel must never be invented without a sentence to go with it:
/// `password_screen` would print the word `offline` to the owner, in English, in both locales.
///
/// One resolver, so the three cannot drift apart again.
String authErrorText(String Function(String) strings, String? lastError) {
  if (lastError == null || lastError.isEmpty) return '';

  const sentences = <String, String>{
    'locked': 'auth.locked',
    'disabled': 'auth.disabled',
    'inRecovery': 'auth.inRecovery',
    'offline': 'auth.offline',
    'expired': 'auth.expired',
    'unavailable': 'auth.unavailable',
    'malformed': 'auth.malformed',
    'failed': 'auth.failed',
  };

  final key = sentences[lastError];
  if (key != null) return strings(key);

  // Not a sentinel: a validation message the server wrote for this field, which is already a
  // sentence in the reader's language. Changing a password sets these, and so does a code.
  return lastError;
}

/// One connected Odoo account, and the companies of it the reader holds.
///
/// V3 §7 describes the active scope as naming "one Odoo connection", then a company or a
/// combined set. The scope here stores company ids and only company ids, and stays that way: a
/// company determines its connection, so no figure was ever computed against the wrong account,
/// and a stored connection would be a second dimension every query, cache key and export row
/// would have to be kept in step with. What was missing is smaller — a reader with companies in
/// two accounts had nothing on the screen saying which account a company sat in — so an account
/// is a *grouping* of the companies already in the filter sheet.
class CompanyAccount {
  const CompanyAccount({required this.id, required this.name, required this.companies});

  /// Null where the server named no account, which is also when [name] is null.
  final int? id;

  /// The account's own name, or null when the server sent none. Never invented from the id:
  /// a group with no name draws no heading.
  final String? name;

  /// In the server's order — the owner's own `sequence` — not re-sorted by name.
  final List<Company> companies;

  /// Exactly this account's companies: what "choose this connection" selects.
  Set<int> get companyIds => {for (final company in companies) company.id};
}

/// [companies] gathered under the Odoo account each belongs to.
///
/// Groups come back in the order their first company appears, so the owner's ordering survives
/// both inside and between them. Companies whose account the server did not name fall into one
/// unnamed group rather than being given a heading this code made up — which is the whole
/// behaviour against a server that sends no `odoo_connection`: one group, and the flat list of
/// chips the sheet drew before.
///
/// Keyed on the account id, never the name: two Odoo accounts may be called the same thing, and
/// collapsing them would tell the reader they were one.
List<CompanyAccount> groupByAccount(List<Company> companies) {
  final order = <int?>[];
  final grouped = <int?, List<Company>>{};
  final names = <int?, String?>{};

  for (final company in companies) {
    final id = company.connectionId;
    if (!grouped.containsKey(id)) {
      order.add(id);
      grouped[id] = [];
      names[id] = company.connectionName;
    }
    grouped[id]!.add(company);
  }

  return [
    for (final id in order)
      CompanyAccount(id: id, name: names[id], companies: List.unmodifiable(grouped[id]!)),
  ];
}

/// What one tap on company [id] makes of the [chosen] ones.
///
/// There is always a company chosen, because figures always belong to one, so the last one
/// cannot be taken away. From every company a tap means that company alone. A reader who may not
/// combine is choosing between companies rather than ticking them.
Set<int> companyTapped(
  Set<int> chosen,
  int id, {
  required int available,
  required bool canCombine,
}) {
  if (!canCombine || chosen.length == available) return {id};
  if (!chosen.contains(id)) return {...chosen, id};

  return chosen.length > 1 ? ({...chosen}..remove(id)) : chosen;
}

/// Period, companies, currency and tax basis — the four things every analytics call carries.
class FiltersController extends ChangeNotifier {
  String preset = 'last_30_days';
  DateTime? customStart;
  DateTime? customEnd;

  /// The companies the figures cover, always named. Empty means only that the session has not
  /// arrived: it was once this app's spelling of "every company", while the server answers a
  /// request that names none for a single one.
  Set<int> companyIds = {};
  String? currency;
  String taxBasis = 'excluding_tax';

  /// How tax is presented in the Business Intelligence engine: excluding, including, the
  /// tax alone, or the full breakdown. Four, not the two the older endpoints take — and
  /// held in step with [taxBasis] so one sheet sets both.
  String tax = 'excluding';

  List<Company> available = const [];

  /// Pairs of [available] that look like one business kept in two Odoo accounts, as the session says it.
  List<({int one, int other})> keptTwice = const [];

  /// Those of them that [chosen] holds both of, by name.
  Iterable<({String one, String other})> keptTwiceIn(Set<int> chosen) sync* {
    final names = {
      for (final company in available)
        if (chosen.contains(company.id)) company.id: company.displayName,
    };
    for (final pair in keptTwice) {
      if ((names[pair.one], names[pair.other]) case (final String one, final String other)) {
        yield (one: one, other: other);
      }
    }
  }

  /// Where each draft stands that the reader made out of an offer of the assistant, by the offer.
  final Map<String, String> drafted = {};

  /// The legal entity and the filing period the Legal Center is looking at.
  final LegalScope legal = LegalScope();

  Map<String, String> _daysAsked() => {
    for (final name in const ['range', 'start', 'end'])
      if (analyticsQuery[name] case final value?) name: '$value',
  };

  /// What the strategic center is looking at. The days, the tax basis and the currency it is read in
  /// are the ones above.
  late final StrategyView strategy = StrategyView(legal, _readIn);

  /// The same for the connectivity center, which shows a company or several in the same way.
  late final EnterpriseView enterprise = EnterpriseView(legal, _readIn);

  Map<String, String> _readIn(StrategyFilter filter) => switch (filter) {
    StrategyFilter.days => _daysAsked(),
    StrategyFilter.basis => {'tax_basis': taxBasis},
    StrategyFilter.currency => {'currency': ?currency},
    _ => const {},
  };

  /// Which office the workforce center is looking at. Its days are the ones above.
  late final WorkforceView workforce = WorkforceView(legal, _daysAsked);

  /// The companies on the screen, once for each way they are on it: those chosen, and those whose
  /// books stand behind the legal entity being read.
  List<Set<int>> get companiesOnShow => [companyIds, legal.companiesOnShow(companyIds)];

  /// The windows the filter sheet offers. The engine resolves nineteen; these are the ones
  /// worth a chip on a phone, and the rest are reachable as a custom range.
  static const presets = [
    'today',
    'yesterday',
    'last_7_days',
    'last_30_days',
    'last_90_days',
    'this_week',
    'last_week',
    'this_month',
    'last_month',
    'month_to_date',
    'this_quarter',
    'last_quarter',
    'this_year',
    'year_to_date',
    'last_year',
  ];

  /// Every window the engine resolves, for a screen that offers the full list.
  static const enginePresets = [
    'today',
    'yesterday',
    'last_7_days',
    'last_14_days',
    'last_30_days',
    'last_60_days',
    'last_90_days',
    'last_180_days',
    'last_365_days',
    'this_week',
    'last_week',
    'this_month',
    'last_month',
    'this_quarter',
    'last_quarter',
    'month_to_date',
    'this_year',
    'year_to_date',
    'last_year',
  ];

  static const taxPresentations = ['excluding', 'including', 'tax_only', 'breakdown'];

  /// Whether this reader holds `reports.view_combined` — V3 §8's permission for a figure that
  /// covers more than one company.
  ///
  /// The filter sheet reads it to decide whether an account's heading is a control or only a
  /// label: "select this account" means "select every company in it", and for an account
  /// holding several that is a combination the server refuses without the permission. False
  /// until something says otherwise, because an affordance that can only produce a 403 is worse
  /// than no affordance. An account of one company is not a combination and needs nothing.
  ///
  /// It lives here rather than being read from `AuthController` because the sheet is given a
  /// [FiltersController] and nothing else; the shell, which holds both, is what sets it.
  bool canCombine = false;

  void setCanCombine(bool value) {
    if (canCombine == value) return;
    canCombine = value;
    notifyListeners();
  }

  /// Called when the reader CHOOSES companies, which is not the same as this app reading some.
  ///
  /// The owner's decision of 2026-12-19: a company selection is stored only by a request that
  /// means to store one. `ResolveCompanyContext` used to treat the presence of a `companies`
  /// parameter as an explicit choice and write it down, and [query] attaches `companies` to
  /// every scoped read once there is a selection — so this app's polling relocated the
  /// reader's other surfaces mid-session and a record list they were reading became a 404 with
  /// no act of theirs. `PUT /api/v1/companies/selection` is the only writer now.
  ///
  /// A callback rather than a repository, because this controller is handed to the filter
  /// sheet and to twenty-four widgets and has never known how to make a request; the shell,
  /// which holds the API client, installs it — exactly as it installs [canCombine]. Null until
  /// it does, and in a test, so nothing here depends on a network being there.
  ///
  /// Fired by [apply], [setCompanies] and [toggleCompany], and only when the set actually
  /// changed. Deliberately NOT by [reset], which ends a session rather than choosing anything,
  /// nor by [setAvailable], which is the grant arriving rather than a reader touching it.
  void Function(Set<int> companyIds)? onCompaniesChosen;

  void _chosen(Set<int> before) {
    if (before.length == companyIds.length && before.containsAll(companyIds)) return;
    onCompaniesChosen?.call({...companyIds});
  }

  /// The companies this reader may choose between have arrived, and with them [landing]: the
  /// ones the server answers a request that names none for.
  ///
  /// A selection already made is kept as far as the reader may still hold it. Where nothing is
  /// left the app takes the server's, so that the control names whose figures these are.
  void setAvailable(List<Company> companies, {Iterable<int> landing = const []}) {
    available = companies;

    if (companies.isNotEmpty) {
      Set<int> allowed(Iterable<int> ids) {
        final held = {
          for (final id in ids)
            if (companies.any((company) => company.id == id)) id,
        };
        return held.length > 1 && !canCombine ? {} : held;
      }

      final kept = allowed(companyIds);
      companyIds = kept.isNotEmpty ? kept : allowed(landing);
    }

    notifyListeners();
  }

  /// The available companies, under the Odoo account each belongs to.
  List<CompanyAccount> get accounts => groupByAccount(available);

  /// True where the reader holds companies in more than one connected Odoo account.
  ///
  /// The one question the filter sheet and the filter button both ask: with a single account
  /// the name is the same word everywhere, so neither the group headings nor the button's
  /// account line appear.
  bool get spansAccounts => accounts.length > 1;

  /// The account whose figures are on the screen, or null when naming one would say nothing.
  ///
  /// Null in four cases, each of them honest silence rather than a gap: the reader holds one
  /// account; the selection is not known yet; it spans two, so no single account is "the"
  /// account; or the server named none.
  ///
  /// Built out of [groupByAccount] rather than beside it, which is the whole point. This
  /// gathered a `Set<String?>` of names while the grouping gathered ids, so two Odoo accounts
  /// that happen to be called the same thing collapsed to one here and stayed two there: a
  /// selection spanning both was labelled with the shared name, and the app bar answered "whose
  /// figures am I reading" with one account's name over figures that combine two.
  String? get activeAccountName {
    if (!spansAccounts) return null;

    final inScope = groupByAccount([
      for (final company in available)
        if (companyIds.contains(company.id)) company,
    ]);

    if (inScope.length != 1) return null;

    final only = inScope.single;
    if (only.id == null) return null;

    final name = only.name;
    return name == null || name.isEmpty ? null : name;
  }

  /// Back to the declared defaults, as if the app had just been installed.
  ///
  /// Called when a session ends. Nothing here was ever cleared: a handset handed from one
  /// reader to the next opened already narrowed to a company and a reporting currency the
  /// new reader never picked, and showed the previous reader's company and Odoo-account
  /// names in the filter sheet until the new session's payload landed. Not a disclosure —
  /// the server intersects the companies this sends with the new reader's own grant — but
  /// the new reader's figures under somebody else's lens.
  ///
  /// [available] and [canCombine] go too: they are the previous reader's grant, and the
  /// shell refills both from the next `/auth/me`.
  void reset() {
    preset = 'last_30_days';
    customStart = null;
    customEnd = null;
    companyIds = {};
    currency = null;
    taxBasis = 'excluding_tax';
    tax = 'excluding';
    available = const [];
    keptTwice = const [];
    canCombine = false;
    drafted.clear();
    legal.reset();
    strategy.reset();
    enterprise.reset();
    workforce.reset();
    notifyListeners();
  }

  void setPreset(String value) {
    preset = value;
    customStart = null;
    customEnd = null;
    notifyListeners();
  }

  void setCustom(DateTime start, DateTime end) {
    preset = 'custom';
    customStart = start;
    customEnd = end;
    notifyListeners();
  }

  void toggleCompany(int id) {
    final before = {...companyIds};
    companyIds.contains(id) ? companyIds.remove(id) : companyIds.add(id);
    _chosen(before);
    notifyListeners();
  }

  void setCompanies(Set<int> ids) {
    final before = {...companyIds};
    companyIds = ids;
    _chosen(before);
    notifyListeners();
  }

  /// A link can lead to a record of a company that is not on screen, and it would be missing from
  /// the page it opens. One of [companies], the reader's own that show the record, comes into view.
  /// Following a link is not choosing a company, so nothing is stored.
  ///
  /// The company that came into view, or null where nothing had to move.
  Company? bringIntoView(List<int> companies) {
    if (companies.isEmpty || companies.any(companyIds.contains)) return null;

    companyIds = {companies.first};
    notifyListeners();

    return available.where((company) => company.id == companies.first).firstOrNull;
  }

  /// What a link names is what its page shows: the days it is about, and the companies where every one
  /// of them is among those the reader may choose, and several only for whoever may see them added.
  /// The days of one company are not shown over another: where its companies cannot come along, nothing
  /// does. As above, nothing is stored.
  void follow(Map<String, String> named) {
    if (!canFollow(named)) return;
    final before = signature;
    final ids = _companiesOf(named);
    if (ids.isNotEmpty) companyIds = {...ids.nonNulls};

    final range = named['range'];
    final (start, end) = (_dayOf(named['start']), _dayOf(named['end']));
    if (presets.contains(range)) {
      preset = range!;
      customStart = customEnd = null;
    } else if (range == 'custom' && start != null && end != null && !end.isBefore(start)) {
      preset = 'custom';
      customStart = start;
      customEnd = end;
    }

    if (signature != before) notifyListeners();
  }

  /// Whether the page a link leads to can show what the link is about. One that names no company is about
  /// those in view.
  bool canFollow(Map<String, String> named) {
    final ids = _companiesOf(named);
    final theirs = {for (final company in available) company.id};

    return ids.isEmpty || theirs.containsAll(ids) && (ids.length == 1 || canCombine);
  }

  static Set<int?> _companiesOf(Map<String, String> named) => {
    for (final id in (named['companies'] ?? '').split(','))
      if (id.isNotEmpty) int.tryParse(id),
  };

  static DateTime? _dayOf(String? said) =>
      RegExp(r'^\d{4}-\d{2}-\d{2}$').hasMatch(said ?? '') ? DateTime.tryParse(said!) : null;

  /// Every company the reader may choose comes into view, for a page that is about all of them. As
  /// above, nothing is stored.
  void bringAllIntoView() {
    final all = {for (final company in available) company.id};
    if (all.length == companyIds.length && all.containsAll(companyIds)) return;

    companyIds = all;
    notifyListeners();
  }

  void setCurrency(String? value) {
    currency = value;
    notifyListeners();
  }

  void setTaxBasis(String value) {
    taxBasis = value;
    tax = value == 'including_tax' ? 'including' : 'excluding';
    notifyListeners();
  }

  /// Commits a whole filter choice as one question.
  ///
  /// The filter sheet collects five things and used to write them back through five
  /// independent notifying setters. Twenty-four widgets listen here and four tabs stay
  /// mounted inside the shell's IndexedStack, so one Apply became seventeen requests, and
  /// three of the four waves named a period, company, tax presentation or currency the
  /// reader had never selected — `range=this_month&tax_basis=excluding_tax` going out for a
  /// reader who had chosen one company, including-tax and AED. With no generation guard
  /// above it (FLT-002, now fixed in `AsyncViewState.refresh`) whichever of those waves
  /// finished last painted its figures under the chosen scope's label.
  ///
  /// So the five fields move together and the listeners hear once — or, when the reader
  /// closes the sheet on the filters it opened with, not at all. The signature is the
  /// authority on "the same question", which is the comparison it was written for and was
  /// never consulted by anything but a paged list's key.
  ///
  /// [tax] is the engine's four-valued presentation, not the two-valued basis. That is
  /// deliberate: the sheet's control has two positions and the model has four, and writing
  /// the control back unconditionally projected four onto two — a reader who had chosen a
  /// VAT breakdown on the Reports Centre and then changed the date silently lost it. The
  /// sheet passes the presentation it opened with unless its own control moved.
  ///
  /// The individual setters stay, for the screens that genuinely change one thing.
  void apply({
    required String preset,
    DateTime? customStart,
    DateTime? customEnd,
    required Set<int> companies,
    required String tax,
    required String? currency,
  }) {
    final before = signature;
    final companiesBefore = {...companyIds};

    if (preset == 'custom' && customStart != null && customEnd != null) {
      this.preset = 'custom';
      this.customStart = customStart;
      this.customEnd = customEnd;
    } else {
      this.preset = preset;
      this.customStart = null;
      this.customEnd = null;
    }

    // Copied, not aliased. `setCompanies` stored the caller's own set, so a sheet that went
    // on editing it moved the scope with no notification and left the signature disagreeing
    // with the listeners.
    companyIds = {...companies};

    if (taxPresentations.contains(tax)) {
      this.tax = tax;
      taxBasis = tax == 'including' ? 'including_tax' : 'excluding_tax';
    }

    this.currency = currency;

    // The reader chose, if they chose a different set. Before the early return: a sheet whose
    // only change was the company set still changes the signature, but putting it after would
    // make that order load-bearing for a request the server has to receive.
    _chosen(companiesBefore);

    if (signature == before) return;
    notifyListeners();
  }

  /// Sets the engine's tax presentation, keeping the older endpoints' two-value basis in
  /// step: a reader who asked for the tax alone has not asked for figures including it.
  void setTax(String value) {
    if (!taxPresentations.contains(value)) return;
    tax = value;
    taxBasis = value == 'including' ? 'including_tax' : 'excluding_tax';
    notifyListeners();
  }

  /// Exactly the shape the API's AnalyticsRequest expects.
  Map<String, dynamic> get query => {
    'range': preset,
    if (preset == 'custom' && customStart != null) 'start': _iso(customStart!),
    if (preset == 'custom' && customEnd != null) 'end': _iso(customEnd!),
    // `companies`, which is what ResolveCompanyContext reads. This sent `company_ids`, a
    // parameter the API does not know, so picking a company in the filter sheet changed
    // nothing: every figure stayed all-companies while the sheet said otherwise.
    if (companyIds.isNotEmpty) 'companies': companyIds.toList()..sort(),
    if (currency != null) 'currency': currency,
    'tax_basis': taxBasis,
  };

  /// The same window, written the way the Business Intelligence engine reads it. The engine
  /// takes a tax *presentation* rather than a basis, and it is the only consumer that
  /// understands the tax-only and breakdown forms.
  Map<String, dynamic> get analyticsQuery => {
    'range': preset,
    if (preset == 'custom' && customStart != null) 'start': _iso(customStart!),
    if (preset == 'custom' && customEnd != null) 'end': _iso(customEnd!),
    if (companyIds.isNotEmpty) 'companies': companyIds.toList()..sort(),
    if (currency != null) 'currency': currency,
    'tax': tax,
  };

  /// One string that changes whenever anything the server would answer differently changes:
  /// the window, the companies, the currency, the tax presentation.
  ///
  /// A paged list keyed on this starts again at page one when the filters move, instead of
  /// appending the new period's rows under the old ones. A screen that cannot re-key — one
  /// holding a `GlobalKey` on its list — listens and calls `refresh()` instead.
  String get signature => [
    preset,
    if (preset == 'custom') _iso(customStart ?? DateTime(0)),
    if (preset == 'custom') _iso(customEnd ?? DateTime(0)),
    (companyIds.toList()..sort()).join(','),
    currency ?? '',
    tax,
  ].join('|');

  /// The same window as [query], written the way the record endpoints read it.
  ///
  /// The preset goes by name, and the server resolves it with the same `DateRange` the
  /// figures use. It used to be resolved here instead, because the record lists took only
  /// explicit dates — which put a second definition of "this month" on a handset whose clock
  /// and timezone the business does not control (ARC-05). A list opened from a figure has to
  /// be that figure's records, and the only way to be sure of that is to ask the same
  /// question in the same words.
  ///
  /// `custom` is the exception, and the honest one: the dates are the reader's own.
  Map<String, dynamic> get recordQuery => {
    'range': preset,
    if (preset == 'custom' && customStart != null) 'from': _iso(customStart!),
    if (preset == 'custom' && customEnd != null) 'to': _iso(customEnd!),
    if (companyIds.isNotEmpty) 'companies': companyIds.toList()..sort(),
  };

  /// The first and last day the current preset covers, inclusive. [today] is for tests.
  ///
  /// For display only — a period line, a date picker's starting point. Nothing sent to the
  /// server is computed here any more: every query names its preset and the server resolves
  /// it, so there is one definition of a calendar month and it is not on this device.
  ///
  /// Today is still the business day rather than the handset's, because a reader in London
  /// at 22:00 is already on tomorrow's figures and the line above their list has to say so.
  (DateTime, DateTime) window([DateTime? today]) {
    final now = today ?? Formats.toBusiness(DateTime.now());
    final t = DateTime(now.year, now.month, now.day);

    if (preset == 'custom' && customStart != null && customEnd != null) {
      return (customStart!, customEnd!);
    }

    DateTime back(int days) => DateTime(t.year, t.month, t.day - days);

    // The business week starts on Saturday here, which is neither Dart's Monday nor its
    // Sunday: weekday 6 is Saturday, so the offset back to the week's first day is the
    // weekday counted from Saturday.
    final sinceWeekStart = (t.weekday + 1) % 7;
    DateTime weekStart(int weeksBack) =>
        DateTime(t.year, t.month, t.day - sinceWeekStart - 7 * weeksBack);
    final quarterFirstMonth = ((t.month - 1) ~/ 3) * 3 + 1;

    return switch (preset) {
      'today' => (t, t),
      'yesterday' => (back(1), back(1)),
      'last_7_days' => (back(6), t),
      'last_14_days' => (back(13), t),
      'last_60_days' => (back(59), t),
      'last_90_days' => (back(89), t),
      'last_180_days' => (back(179), t),
      'last_365_days' => (back(364), t),
      'this_week' => (weekStart(0), t),
      'last_week' => (weekStart(1), weekStart(0).subtract(const Duration(days: 1))),
      'this_month' || 'month_to_date' => (DateTime(t.year, t.month, 1), t),
      // Day zero of this month is the last day of the one before it, whatever its length.
      'last_month' => (DateTime(t.year, t.month - 1, 1), DateTime(t.year, t.month, 0)),
      'this_quarter' => (DateTime(t.year, quarterFirstMonth, 1), t),
      'last_quarter' => (
        DateTime(t.year, quarterFirstMonth - 3, 1),
        DateTime(t.year, quarterFirstMonth, 0),
      ),
      'this_year' || 'year_to_date' => (DateTime(t.year, 1, 1), t),
      'last_year' => (DateTime(t.year - 1, 1, 1), DateTime(t.year - 1, 12, 31)),
      _ => (back(29), t),
    };
  }

  /// How wide a place of a drawing over this period is: a day, a week or a month, so that it holds as many as a phone
  /// can show. The server counts what falls into each.
  String get grain => switch (window()) {
    (final from, final to) => switch (to.difference(from).inDays + 1) {
      <= 31 => 'day',
      <= 120 => 'week',
      _ => 'month',
    },
  };

  static String _iso(DateTime d) =>
      '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';
}

/// Theme, language and the biometric lock. Persisted, because being asked twice for the
/// same preference is how an app feels careless.
class SettingsController extends ChangeNotifier {
  /// Dark until somebody chooses: this is the product's own dress. Following the device is a choice too.
  ThemeMode themeMode = ThemeMode.dark;
  Locale locale = const Locale('ar');
  bool biometricLock = false;
  bool biometricAvailable = false;

  Future<void> load() async {
    final prefs = await SharedPreferences.getInstance();
    themeMode = switch (prefs.getString('premier.theme')) {
      'light' => ThemeMode.light,
      'system' => ThemeMode.system,
      _ => ThemeMode.dark,
    };
    locale = Locale(prefs.getString('premier.locale') ?? 'ar');
    biometricLock = prefs.getBool('premier.biometric') ?? false;
    notifyListeners();
  }

  Future<void> setThemeMode(ThemeMode mode) async {
    themeMode = mode;
    notifyListeners();
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('premier.theme', mode.name);
  }

  Future<void> setLocale(Locale value) async {
    locale = value;
    notifyListeners();
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('premier.locale', value.languageCode);
  }

  Future<void> setBiometricLock(bool value) async {
    biometricLock = value;
    notifyListeners();
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool('premier.biometric', value);
  }

  void setBiometricAvailable(bool value) {
    if (biometricAvailable == value) return;
    biometricAvailable = value;
    notifyListeners();
  }
}
