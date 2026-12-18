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
import '../data/downloads.dart';
import '../data/repositories.dart';
import '../models/records.dart';

enum AuthStage {
  starting,
  needsServer,
  signedOut,
  twoFactor,
  mustChangePassword,
  locked,
  ready,

  /// This build and the server disagree on the shape of a response. Nothing is shown but the
  /// reason, because every figure past this point would be a guess.
  contractMismatch,
}

class AuthController extends ChangeNotifier {
  /// `httpClient` exists for the screenshot harness and for tests: it is handed to every
  /// [ApiClient] this controller builds, so a screen can be rendered against recorded
  /// answers instead of a server. Production passes nothing and gets a real client.
  AuthController({SecureStore? store, http.Client? httpClient})
    : _store = store ?? SecureStore(),
      // ignore: prefer_initializing_formals — kept named for symmetry with `store`.
      _httpClient = httpClient;

  final SecureStore _store;
  final http.Client? _httpClient;

  AuthStage stage = AuthStage.starting;
  SessionUser? user;
  String? serverBase;
  String? _twoFactorChallenge;
  String? lastError;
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
  NotificationsRepository get notifications => NotificationsRepository(api);
  ExportsRepository get exports => ExportsRepository(api);
  ReportsRepository get reports => ReportsRepository(api);
  SubscriptionsRepository get subscriptions => SubscriptionsRepository(api);
  PlanningRepository get planning => PlanningRepository(api);
  TargetsRepository get targets => TargetsRepository(api);

  BrandsRepository get brands => BrandsRepository(api);
  DashboardsRepository get dashboards => DashboardsRepository(api);
  Downloads get downloads => Downloads(api);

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
      final me = await auth.me();
      user = me;
      stage = me.mustChangePassword ? AuthStage.mustChangePassword : AuthStage.ready;
    } on ApiException catch (error) {
      if (error.isContractMismatch) {
        // The client already switched to the mismatch screen on its way out. Falling through
        // to the branches below would overwrite that with "signed out", which is both wrong
        // and an invitation to sign in again on a build that cannot read the answer.
        contractError = error;
        stage = AuthStage.contractMismatch;
      } else if (error.isUnauthenticated) {
        await _store.clearToken();
        stage = AuthStage.signedOut;
        // Without this the login screen shows nothing at all, and the owner is left to guess
        // why they are looking at it again.
        lastError = 'expired';
      } else if (error.isOffline) {
        // Offline with a token is not signed out. Staying on the dashboard with whatever is
        // cached is right; pushing someone to a login screen they cannot complete is not.
        stage = user == null ? AuthStage.signedOut : AuthStage.ready;
        lastError = 'offline';
      } else {
        // A 500 or a 503 here used to put the server's own message into `lastError`, which
        // the login screen did not recognise and therefore rendered as "those details were
        // not accepted" — blaming the owner for the server being down.
        stage = AuthStage.signedOut;
        lastError = 'unavailable';
      }
    }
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
    _api = ApiClient(
      baseUrl: base,
      readToken: _store.readToken,
      inner: _httpClient,
      onUnauthenticated: () {
        unawaited(_store.clearToken());
        user = null;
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
    );
    _api!.locale = apiLocale;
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
      lastError = _signInErrorFor(error);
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
    // Exports already on the handset go with the session. A downloaded file is a snapshot
    // of figures this person was entitled to at the time, and the next person holding the
    // phone may not be entitled to any of it.
    try {
      await downloads.clear();
    } on Exception {
      // Nothing was downloaded, or the directory is already gone.
    } on StateError {
      // No server configured: there is nothing to have downloaded.
    }
    await _store.clearAll();
    user = null;
    stage = AuthStage.signedOut;
    notifyListeners();
  }

  Future<bool> changePassword({
    required String current,
    required String next,
    required String confirmation,
  }) async {
    busy = true;
    lastError = null;
    notifyListeners();
    try {
      await auth.changePassword(current: current, next: next, confirmation: confirmation);
      await refreshSession();
      return true;
    } on ApiException catch (error) {
      lastError = error.errors.values.firstOrNull?.firstOrNull ?? error.message;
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
    'offline': 'auth.offline',
    'expired': 'auth.expired',
    'unavailable': 'auth.unavailable',
    'failed': 'auth.failed',
  };

  final key = sentences[lastError];
  if (key != null) return strings(key);

  // Not a sentinel: a validation message the server wrote for this field, which is already a
  // sentence in the reader's language. `changePassword` is the one path that sets these.
  return lastError;
}

/// Period, companies, currency and tax basis — the four things every analytics call carries.
class FiltersController extends ChangeNotifier {
  String preset = 'last_30_days';
  DateTime? customStart;
  DateTime? customEnd;
  Set<int> companyIds = {};
  String? currency;
  String taxBasis = 'excluding_tax';

  /// How tax is presented in the Business Intelligence engine: excluding, including, the
  /// tax alone, or the full breakdown. Four, not the two the older endpoints take — and
  /// held in step with [taxBasis] so one sheet sets both.
  String tax = 'excluding';

  List<Company> available = const [];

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

  void setAvailable(List<Company> companies) {
    available = companies;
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
    companyIds.contains(id) ? companyIds.remove(id) : companyIds.add(id);
    notifyListeners();
  }

  void setCompanies(Set<int> ids) {
    companyIds = ids;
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

  /// Sets the engine's tax presentation, keeping the older endpoints' two-value basis in
  /// step: a reader who asked for the tax alone has not asked for figures including it.
  void setTax(String value) {
    if (!taxPresentations.contains(value)) return;
    tax = value;
    taxBasis = value == 'including' ? 'including_tax' : 'excluding_tax';
    notifyListeners();
  }

  /// Exactly the shape the API's AnalyticsRequest expects. An empty company set means
  /// "everything I am allowed to see" and is sent as nothing at all, not as a guess.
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

  static String _iso(DateTime d) =>
      '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';
}

/// Theme, language and the biometric lock. Persisted, because being asked twice for the
/// same preference is how an app feels careless.
class SettingsController extends ChangeNotifier {
  ThemeMode themeMode = ThemeMode.system;
  Locale locale = const Locale('ar');
  bool biometricLock = false;
  bool biometricAvailable = false;

  Future<void> load() async {
    final prefs = await SharedPreferences.getInstance();
    themeMode = switch (prefs.getString('premier.theme')) {
      'light' => ThemeMode.light,
      'dark' => ThemeMode.dark,
      _ => ThemeMode.system,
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
