/// What the app asks the backend for.
///
/// Thin on purpose: the backend already decided what a KPI means, which companies a person
/// may see and how a currency was converted. Re-deriving any of that on the phone would be a
/// second source of truth, and a second source of truth for money is a bug waiting for a
/// board meeting.
library;

import '../core/api_client.dart';
import '../models/analysis.dart';
import '../models/ask_about.dart';
import '../models/assistant.dart';
import '../models/dashboards.dart';
import '../models/decisions.dart';
import '../models/definitions.dart';
import '../models/exports.dart';
import '../models/forecast.dart';
import '../models/insights.dart';
import '../models/segmentation.dart';
import '../models/subscriptions.dart';
import '../models/user_admin.dart';
import '../models/targets.dart';
import '../models/what_if.dart';
import 'open_questions.dart';
import '../models/reports.dart';
import '../models/brands.dart';
import '../models/budgets.dart';
import '../models/concentration.dart';
import '../models/customer_products.dart';
import '../models/odoo_admin.dart';
import '../models/platform_errors.dart';
import '../models/metric_registry.dart';
import '../models/planning.dart';
import '../models/records.dart';
import '../models/stock_items.dart';
import '../models/json.dart';
import 'every_company.dart';
import 'legal_choices.dart';

class AuthRepository {
  AuthRepository(this._api);

  final ApiClient _api;

  /// Returns either a token or a two-factor challenge; the API answers with one or the other.
  Future<Map<String, dynamic>> signIn({
    required String email,
    required String password,
    String? deviceName,
  }) => _api.post(
    '/auth/login',
    body: {'email': email, 'password': password, 'device_name': ?deviceName},
  );

  /// Exchanges the handle from a two-factor sign-in for a token.
  ///
  /// The field is `challenge_token`, which is what the server returns and what it requires
  /// back. This sent `challenge` and read `challenge`, so every account with two-factor
  /// authentication enabled was locked out of the app entirely — and the 422 surfaced as the
  /// generic "wrong code", so the owner would have concluded their authenticator was broken.
  Future<Map<String, dynamic>> twoFactor({
    required String challenge,
    String? code,
    String? recoveryCode,
  }) => _api.post(
    '/auth/login/two-factor',
    body: {'challenge_token': challenge, 'code': ?code, 'recovery_code': ?recoveryCode},
  );

  /// Sign in with a Google or Apple ID token — V4-OPS.
  ///
  /// Answers exactly what [signIn] answers: a token, or a two-factor challenge to exchange at
  /// the same [twoFactor] endpoint. Not a parallel flow — the same one, because a second path
  /// to the same challenge is a second path to get it wrong.
  ///
  /// **The `idToken` cannot be obtained by this app today.** Getting one means completing
  /// Google's or Apple's own native flow, which needs a platform plugin this app does not
  /// depend on, native signing configuration, and a device or simulator to verify on — none of
  /// which exist here. So this method is written and the sign-in screen offers no button:
  /// a button that cannot produce a token is a worse answer than no button, and the owner's own
  /// rule is not to ship a control whose adapter is missing. What IS usable today is the other
  /// half — [federatedIdentities] and [unlinkFederated] — because revoking a way into an
  /// account must not wait on a plugin.
  Future<Map<String, dynamic>> signInWithProvider({
    required String provider,
    required String idToken,
    String? deviceName,
  }) => _api.post(
    '/auth/login/federated',
    body: {'provider': provider, 'id_token': idToken, 'device_name': ?deviceName},
  );

  /// The Google and Apple accounts that can open this account.
  Future<List<FederatedIdentity>> federatedIdentities() async {
    // `listOf` answers `List<dynamic>`, and `whereType` is what narrows it — a plain `.map`
    // would hand `FederatedIdentity.from` a `dynamic` and fail to compile.
    final rows = listOf((await _api.get('/auth/federated'))['data']);

    return rows
        .whereType<Map<String, dynamic>>()
        .map(FederatedIdentity.from)
        .toList(growable: false);
  }

  /// Remove one. Needs no password reconfirmation: it can only narrow access, and making
  /// revocation harder than linking is how a compromised link stays live.
  Future<void> unlinkFederated(String provider) async {
    await _api.delete('/auth/federated/$provider');
  }

  /// Whoever is signed in. [onShow] is as in [SessionUser.onShow].
  Future<SessionUser> me({List<Set<int>> Function()? onShow}) async =>
      SessionUser.from(await _api.get('/auth/me'), onShow: onShow);

  /// Why a page is closed to this reader: the permissions it needs, whether one of them is enough, and
  /// up to three people who can give them.
  Future<Map<String, dynamic>> whyClosed(String page) async =>
      mapOf((await _api.get('/auth/pages/$page'))['data']);

  /// Proves, mid-session, that the person holding this token still holds the credentials.
  ///
  /// Asked for by `EnsureRecentAuthentication` before an administrative act. The password is
  /// always required; a second factor is required too where the account has one, because an
  /// attacker holding only the password would otherwise clear a gate that account's own
  /// second factor was meant to guard.
  ///
  /// Nothing here issues or extends a token, and a refusal leaves the session exactly as it
  /// was — a mistyped password costs a retry, not a sign-out. The window the confirmation
  /// opens is recorded against this device's token alone, so confirming on a laptop does not
  /// quietly unlock the phone.
  ///
  /// [strong] is for letting somebody into an account: the password and a code of the authenticator,
  /// good for one act.
  Future<Map<String, dynamic>> reauthenticate({
    required String password,
    String? code,
    String? recoveryCode,
    bool strong = false,
  }) => _api.post(
    '/auth/reauthenticate',
    body: {
      'password': password,
      'code': ?code,
      'recovery_code': ?recoveryCode,
      if (strong) 'strong': true,
    },
  );

  Future<void> signOut() => _api.post('/auth/logout');

  Future<void> signOutEverywhere() => _api.post('/auth/logout-all');

  Future<void> changePassword({
    required String current,
    required String next,
    required String confirmation,
  }) => _api.put(
    '/auth/password',
    body: {'current_password': current, 'password': next, 'password_confirmation': confirmation},
  );

  /// Adds an authenticator to this account. It counts once a code from it was right.
  Future<Map<String, dynamic>> beginSecondFactor(String password) =>
      _api.post('/auth/two-factor/begin', body: {'current_password': password});

  Future<Map<String, dynamic>> confirmSecondFactor(String code) =>
      _api.post('/auth/two-factor/confirm', body: {'code': code});

  /// [proof] is the password and, beside it, a code or a recovery code.
  Future<Map<String, dynamic>> newRecoveryCodes(Map<String, dynamic> proof) =>
      _api.post('/auth/two-factor/recovery-codes', body: proof);

  Future<Map<String, dynamic>> switchSecondFactorOff(Map<String, dynamic> proof) =>
      _api.delete('/auth/two-factor', body: proof);

  /// Every device this account is signed in on.
  Future<Map<String, dynamic>> sessions() => _api.get('/auth/sessions');

  Future<Map<String, dynamic>> endSession(int id) => _api.delete('/auth/sessions/$id');

  /// Registers this handset for push. The token comes from whatever messaging service the
  /// build is wired to; the app does not invent one, and a build with no push service simply
  /// never calls this.
  ///
  /// `token` and `device_name`, not `push_token` and `name`: the endpoint requires the first
  /// pair, so the version of this call that sent the second pair could never have registered
  /// a device at all. `locale` is sent because the push is written in the device's own
  /// language, and the server has no other way to know which that is.
  Future<Map<String, dynamic>> registerDevice({
    required String name,
    required String platform,
    required String pushToken,
    String? locale,
    String? appVersion,
    String? osVersion,
    String? deviceModel,
  }) => _api.post(
    '/auth/devices',
    body: {
      'token': pushToken,
      'platform': platform,
      'device_name': name,
      'locale': ?locale,
      'app_version': ?appVersion,
      'os_version': ?osVersion,
      'device_model': ?deviceModel,
    },
  );
}

class AnalyticsRepository {
  AnalyticsRepository(this._api);

  final ApiClient _api;

  Future<List<Company>> companies() async {
    final body = await _api.get('/companies');
    return ((body['data'] as List?) ?? const [])
        .whereType<Map>()
        .map((c) => Company.from(c.cast<String, dynamic>()))
        .toList();
  }

  /// Tells the server which companies the reader has chosen — the one request that stores it.
  ///
  /// The owner's decision of 2026-12-19. Until it, `ResolveCompanyContext` read the presence of
  /// a `companies` parameter as an explicit choice and wrote it down, and
  /// [FiltersController.query] attaches `companies` to every scoped read once the reader has a
  /// selection — so this app's background polling moved the reader's web tabs, and a web tab
  /// moved this app. A read is now only answered; this is what chooses.
  ///
  /// Sorted, as every other company payload here is, so two identical choices are one request
  /// body.
  Future<Map<String, dynamic>> chooseCompanies(Set<int> companyIds) =>
      _api.put('/companies/selection', body: {'companies': companyIds.toList()..sort()});

  Future<Map<String, dynamic>> dashboard(Map<String, dynamic> query) async =>
      (await _api.get('/dashboard', query: query))['data'] as Map<String, dynamic>? ?? const {};

  Future<Map<String, dynamic>> sales(Map<String, dynamic> query) async =>
      (await _api.get('/sales', query: query))['data'] as Map<String, dynamic>? ?? const {};

  Future<Map<String, dynamic>> finance(Map<String, dynamic> query) async =>
      (await _api.get('/finance', query: query))['data'] as Map<String, dynamic>? ?? const {};

  Future<Map<String, dynamic>> inventory(Map<String, dynamic> query) async =>
      (await _api.get('/inventory', query: query))['data'] as Map<String, dynamic>? ?? const {};

  Future<Map<String, dynamic>> definitions() => _api.get('/kpis/definitions');

  /// The same catalogue, read into objects for the screen that lists it.
  ///
  /// The raw form above is still used where only one entry is wanted beside a figure; this
  /// one is for the reference screen, which needs every entry and needs to search them.
  Future<DefinitionsAnswer> definitionCatalogue() async =>
      DefinitionsAnswer.from(await _api.get('/kpis/definitions'));
}

/// The Business Intelligence engine: the Statistics Centre, the Data Explorer and the
/// questions the owner saved.
///
/// Every call sends a filter set and reads an answer; none of them sends a query. The
/// definitions the Explorer saves are structured documents the server validates and stores
/// by version, so a question written on the phone runs identically on the web and neither
/// client can smuggle anything executable into one.
class IntelligenceRepository {
  IntelligenceRepository(this._api);

  final ApiClient _api;

  /// The sections and panels this reader may open, with the choices the Centre offers.
  Future<StatisticsCentre> centre(Map<String, dynamic> query) async =>
      StatisticsCentre.from(await _api.get('/statistics', query: query));

  /// One panel's answer. [overrides] carries the reader's own choices — a different bucket,
  /// a different sort, more rows — over the panel's declared defaults.
  Future<AnalysisResult> panel(String id, Map<String, dynamic> query) async =>
      AnalysisResult.from(await _api.get('/statistics/panels/$id', query: query));

  /// A ranked or bucketed question, asked at the same door the web asks it: identifiers
  /// only — which figures, which breakdown, which order, how many rows — never a query. The
  /// server assembles it from its own registries, ranks the whole filtered set and returns
  /// the page, so a ranking on the phone is the ranking on the web.
  Future<AnalysisResult> query(Map<String, dynamic> body) async =>
      AnalysisResult.from(await _api.post('/analytics/query', body: body));

  /// The same question, answered into a file rather than a payload.
  ///
  /// Not a spreadsheet written here out of the rows in memory: that file would lose every
  /// figure the engine withheld as unavailable, round money to whatever Dart thinks a dinar
  /// is, and carry none of the period, currency, order or comparison window a file is read
  /// out of context without. The server writes it, from the same question the list came
  /// from, and answers with the record. [Downloads] streams the bytes.
  ///
  /// [scope] is `page` — the rows the reader is looking at — or `all`, every group behind
  /// them. Returns the download path and the name to save it under.
  Future<({String path, String filename, int? rows})> exportQuery(
    Map<String, dynamic> body, {
    required String format,
    String scope = 'page',
  }) async {
    final answer = await _api.post(
      '/analytics/query/export',
      body: {...body, 'format': format, 'scope': scope},
    );

    final data = mapOf(answer['data']);
    final url = '${data['download_url'] ?? ''}';
    final token = url.isEmpty ? '' : url.split('/').last;

    if (token.isEmpty) {
      throw ApiException(
        status: 0,
        code: 'export_unfinished',
        message: '${data['status'] ?? 'The file was not produced.'}',
      );
    }

    return (
      path: '/exports/download/$token',
      filename: 'premier-view-${DateTime.now().toIso8601String().substring(0, 10)}.$format',
      rows: data['row_count'] as int?,
    );
  }

  /// An answer to a question assembled in the Explorer, which the server validates before
  /// it runs.
  Future<AnalysisResult> explore(Map<String, dynamic> definition) async =>
      AnalysisResult.from(await _api.post('/statistics/explore', body: definition));

  /// What the measured history of one figure suggests comes next, and which of its buckets
  /// the engine could not explain. The server reads the history through the same engine as
  /// every other question, so a projection of revenue starts from the revenue the dashboard
  /// shows — this client never computes a figure of its own.
  Future<Forecast> forecast(Map<String, dynamic> query) async =>
      Forecast.from(await _api.get('/analytics/forecast', query: query));

  Future<List<MetricInfo>> metrics(Map<String, dynamic> query) async {
    final body = await _api.get('/analytics/metrics', query: query);
    return ((body['data'] as List?) ?? const [])
        .whereType<Map>()
        .map((m) => MetricInfo.from(m.cast<String, dynamic>()))
        .toList();
  }

  /// The same answer, read as a dictionary the figure hints can speak — V3 §29.
  ///
  /// [metrics] above reads the registry as a list of *choices*: what the Explorer may measure,
  /// how each aggregates, which breakdowns it supports. This reads the same rows as
  /// *explanations*, so `MetricDictionaryScope` can be installed over a screen whose figures
  /// are registry ids rather than dashboard ones. `GET /inventory/by-item` names
  /// `stock_quantity`, `reserved_quantity` and `available_quantity` in its `meta.figures`
  /// precisely so a client binds its disclosure to the figures the engine computed, and
  /// `GET /kpis/definitions` — the only catalogue this app's hints read until now — carries
  /// none of the three.
  ///
  /// The two halves of the dictionary are never merged: see `models/metric_registry.dart` for
  /// why a screen speaks the half its figures came from and no other.
  Future<DefinitionsAnswer> metricCatalogue(Map<String, dynamic> query) async =>
      MetricRegistryCatalogue.from(await _api.get('/analytics/metrics', query: query));

  Future<List<DimensionInfo>> dimensions(Map<String, dynamic> query) async {
    final body = await _api.get('/analytics/dimensions', query: query);
    return ((body['data'] as List?) ?? const [])
        .whereType<Map>()
        .map((d) => DimensionInfo.from(d.cast<String, dynamic>()))
        .toList();
  }

  Future<List<SavedAnalysis>> saved({String kind = 'analysis'}) async {
    final body = await _api.get('/saved-analyses', query: {'kind': kind});
    return ((body['data'] as List?) ?? const [])
        .whereType<Map>()
        .map((a) => SavedAnalysis.from(a.cast<String, dynamic>()))
        .toList();
  }

  Future<SavedAnalysis> save({
    required String name,
    required Map<String, dynamic> definition,
    String? description,
    bool shared = false,
    String kind = 'analysis',
  }) async {
    final body = await _api.post(
      '/saved-analyses',
      body: {
        'name': name,
        'description': ?description,
        'kind': kind,
        'shared': shared,
        'definition': definition,
      },
    );

    return SavedAnalysis.from(mapOf(body['data']));
  }

  /// Runs a saved question. The server resolves its definition against this reader's own
  /// permissions and companies afresh, so a shared question carries no access with it.
  Future<AnalysisResult> run(int id, Map<String, dynamic> query) async =>
      AnalysisResult.from(await _api.get('/saved-analyses/$id/run', query: query));

  Future<void> remove(int id) => _api.delete('/saved-analyses/$id');

  /// What stands out about the period, and what could not be looked at.
  ///
  /// Detectors, not a model: the same six checks the web dashboard runs, computed from the
  /// same registry, so a finding read on the phone is the finding read at the desk.
  Future<InsightsAnswer> insights(Map<String, dynamic> query) async =>
      InsightsAnswer.from(await _api.get('/insights', query: query));

  /// The findings this reader saved or gave themselves a date for.
  Future<DecisionBook> decisions() async =>
      DecisionBook.from(await _api.get('/insights/decisions'));

  /// Files a decision about a finding.
  ///
  /// What is stored is the finding's identity — detector, subject, period and scope — not its
  /// figures: opening it later measures the period again. [followUpOn] may be left out for a
  /// follow-up without a date, which is not the same as an overdue one.
  Future<void> decide({
    required String kind,
    required String state,
    required String periodStart,
    required String periodEnd,
    required List<int> companies,
    String? subject,
    String? note,
    String? followUpOn,
  }) => _api.post(
    '/insights/decisions',
    body: {
      'kind': kind,
      'state': state,
      'period_start': periodStart,
      'period_end': periodEnd,
      'companies': companies,
      'subject': ?subject,
      'note': ?note,
      'follow_up_on': ?followUpOn,
    },
  );

  /// Withdraws one. The finding itself is untouched: it will be found again next time the
  /// checks run, which is the point — a decision is about the owner, not about the figures.
  Future<void> forget(int id) => _api.delete('/insights/decisions/$id');

  /// Which figures can be classified at all, and which breakdowns are worth ranking.
  ///
  /// Asked of the server rather than guessed: a figure whose parts do not add to its whole —
  /// a distinct count, a ratio — has no share to apportion, and the server is the only thing
  /// that knows which of the ninety-two those are.
  Future<AbcOptions> concentrationOptions(Map<String, dynamic> query) async =>
      AbcOptions.from(await _api.get('/analytics/abc/options', query: query));

  /// One run of the concentration analysis: the ranking, the classes, and the sentence that
  /// says what the shares are shares OF.
  Future<Concentration> concentration(
    Map<String, dynamic> query, {
    required String metric,
    required String dimension,
    int? limit,
  }) async => Concentration.from(
    await _api.get(
      '/analytics/abc',
      query: {...query, 'metric': metric, 'dimension': dimension, 'limit': ?limit},
    ),
  );
}

/// The assistant: conversations, and whether there is one to have.
///
/// Every call is re-authorised on the server against today's permissions, including reads of
/// conversations this reader wrote themselves. A company taken away is a company whose
/// figures stop coming back through old turns too, which is why `withheld` exists.
class AssistantRepository {
  AssistantRepository(this._api);

  final ApiClient _api;

  /// Whether the owner has configured and switched the assistant on, and what is missing.
  /// The blockers arrive as sentences; the handset prints them rather than deciding what
  /// counts as ready.
  Future<AssistantStatus> status() async => AssistantStatus.from(await _api.get('/ai/status'));

  /// [about] is what they were asked about, as `strategy_company:3`. All of them without it.
  Future<List<Conversation>> conversations({String? about}) async {
    final body = await _api.get('/ai/conversations', query: {'about': ?about});
    return ((body['data'] as List?) ?? const [])
        .whereType<Map>()
        .map((row) => Conversation.from(row.cast<String, dynamic>()))
        .toList();
  }

  Future<Conversation> conversation(int id) async {
    final body = await _api.get('/ai/conversations/$id');
    final meta = mapOf(body['meta']);

    return Conversation.from(
      mapOf(body['data']).cast<String, dynamic>(),
      withheld: meta['withheld'] is int ? meta['withheld'] as int : 0,
    );
  }

  /// What the server will accept as an attachment. Asked for rather than assumed: the
  /// limits are the server's, and a handset that hard-coded them would start refusing files
  /// the server would have taken, or taking files it would not.
  Future<AttachmentLimits> attachmentLimits() async {
    final node = (await _capabilities())['attachments'] as Map?;

    return node == null
        ? AttachmentLimits.none
        : AttachmentLimits.from(node.cast<String, dynamic>());
  }

  /// What voice can do here. Read from the same endpoint, in one call where the screen needs
  /// both — see [capabilities].
  Future<VoiceLimits> voiceLimits() async {
    final node = (await _capabilities())['voice'] as Map?;

    return node == null ? VoiceLimits.none : VoiceLimits.from(node.cast<String, dynamic>());
  }

  /// Attachments and voice together, which is what the assistant screen actually wants: one
  /// request rather than two for the same payload.
  Future<({AttachmentLimits files, VoiceLimits voice, AskCapability ask})> capabilities() async {
    final data = await _capabilities();
    final files = data['attachments'] as Map?;
    final voice = data['voice'] as Map?;
    final ask = data['ask_about'] as Map?;

    return (
      files: files == null
          ? AttachmentLimits.none
          : AttachmentLimits.from(files.cast<String, dynamic>()),
      voice: voice == null ? VoiceLimits.none : VoiceLimits.from(voice.cast<String, dynamic>()),
      ask: ask == null ? AskCapability.none : AskCapability.from(ask.cast<String, dynamic>()),
    );
  }

  /// Which record kinds this reader may ask about, and what each offers.
  ///
  /// Asked for by the record screens so a button is never drawn on a module the reader cannot
  /// open. An action that always fails teaches the reader to ignore the row it sits in.
  Future<AskCapability> askCapability() async {
    final node = (await _capabilities())['ask_about'] as Map?;

    return node == null ? AskCapability.none : AskCapability.from(node.cast<String, dynamic>());
  }

  Future<Map<String, dynamic>> _capabilities() async {
    final body = await _api.get('/ai/capabilities');

    return mapOf(body['data']).cast<String, dynamic>();
  }

  /// Sends a recording to Premier's own gateway and returns the words it heard.
  ///
  /// Not to the handset's own recogniser, which ships audio to Google: a spoken question here
  /// names a customer and a figure, so that would put business speech in front of a provider
  /// the owner never approved. The file is uploaded as it is read from disk — see
  /// `ApiClient.upload` — and the caller deletes it as soon as this returns.
  ///
  /// What comes back goes in the composer. Nothing here asks the question: a recogniser that
  /// hears one customer's name as another would otherwise produce a confident answer about the
  /// wrong company with no moment at which the reader could notice.
  Future<Transcript> transcribe({
    required String filePath,
    required String filename,
    required String language,
    int? seconds,
  }) async {
    final body = await _api.upload(
      '/ai/conversations/voice/transcribe',
      field: 'recording',
      filePath: filePath,
      filename: filename,
      fields: {'language': language, if (seconds != null) 'seconds': '$seconds'},
    );

    return Transcript.from(mapOf(body['data']).cast<String, dynamic>());
  }

  /// Sends a file to a conversation, starting one if there is none yet. The file is read
  /// from disk as it goes — see `ApiClient.upload`.
  ///
  /// Returns the conversation the file now belongs to and the server's account of the file,
  /// including the cases where nothing could be read out of it.
  Future<({int conversation, Attachment attachment})> attach({
    required String filePath,
    required String filename,
    int? conversation,
  }) async {
    final body = await _api.upload(
      '/ai/conversations/attachments',
      field: 'file',
      filePath: filePath,
      filename: filename,
      fields: {if (conversation != null) 'conversation_id': '$conversation'},
    );

    final data = mapOf(body['data']).cast<String, dynamic>();
    final owner = mapOf(data['conversation']).cast<String, dynamic>();

    return (
      conversation: owner['id'] is int ? owner['id'] as int : (conversation ?? 0),
      attachment: Attachment.from(mapOf(data['attachment']).cast<String, dynamic>()),
    );
  }

  /// Takes a file off a conversation. The server deletes the stored bytes with it.
  Future<void> detach(int attachment) => _api.delete('/ai/conversations/attachments/$attachment');

  /// Asks a question, in an existing conversation or a new one. The answer comes back whole:
  /// the conversation as it now stands, and the turn that was just added to it.
  ///
  /// [attachments] are ids of files already on the conversation. The server re-checks every
  /// one against this reader and this conversation; sending an id here is a request, not a
  /// grant.
  /// [context] is the subject the question was asked from, built by [askContext]: a kind, an
  /// id, and the period, currency and tax basis on screen. The server resolves it to a record
  /// it has confirmed this reader may open, and refuses the question otherwise.
  ///
  /// [intent] names one of the actions the server offered for that kind, instead of a typed
  /// question. The sentence is then written on the server, which is what keeps this handset
  /// and the browser asking the model the same thing — and means no prose composed here is
  /// ever handed to a model.
  ///
  /// [inView] is whose records are read, `{entities, companies}`, where the subject says so itself and does not
  /// leave it to what was chosen elsewhere.
  ///
  /// [apart] is said where the reader began another conversation on purpose while the first answer
  /// was still coming. Otherwise a question without a conversation goes into the one that waits for
  /// its first answer about the same thing, and the answer says that it `joined` it. [waitsFor] is the
  /// conversation the question was told to wait for before.
  Future<Answered> ask({
    String? question,
    Map<String, dynamic>? context,
    String? intent,
    int? conversation,
    List<int> attachments = const [],
    Map<String, dynamic> inView = const {},
    bool apart = false,
    int? waitsFor,
  }) async {
    final body = await _api.post(
      '/ai/conversations/ask',
      body: {
        ...inView,
        'question': ?question,
        'context': ?context,
        'intent': ?intent,
        'conversation_id': ?(waitsFor ?? conversation),
        if (waitsFor != null) 'waited': true,
        if (attachments.isNotEmpty) 'attachment_ids': attachments,
        if (apart) 'apart': true,
      },
    );

    final data = mapOf(body['data']).cast<String, dynamic>();

    return (
      conversation: Conversation.from(mapOf(data['conversation']).cast<String, dynamic>()),
      // The server's own record of the question, which carries the subject it resolved and
      // the wording it composed. Not rebuilt from the text in the composer: a question asked
      // by pressing a button has no text in the composer to rebuild it from.
      question: ChatMessage.from(mapOf(data['question']).cast<String, dynamic>()),
      message: ChatMessage.from(mapOf(data['message']).cast<String, dynamic>()),
      joined: data['joined'] == true,
    );
  }

  Future<void> remove(int id) => _api.delete('/ai/conversations/$id');
}

class RecordsRepository {
  RecordsRepository(this._api);

  final ApiClient _api;

  Future<Page<OrderRow>> orders(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/orders', query: query), OrderRow.from);

  Future<Map<String, dynamic>> order(int id) async =>
      (await _api.get('/orders/$id'))['data'] as Map<String, dynamic>? ?? const {};

  /// The id is the counterparty identity — `"<connectionId>:<odooId>"` — and not a local
  /// key or a bare Odoo id: the same customer must be one record whichever company it traded
  /// with, and two connected Odoo accounts both number their partners from 1.
  Future<Page<CustomerRow>> customers(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/customers', query: query), CustomerRow.from);

  Future<Map<String, dynamic>> customer(String id, Map<String, dynamic> query) async =>
      (await _api.get('/customers/$id', query: query))['data'] as Map<String, dynamic>? ?? const {};

  /// Segments are measured over their own window, so the page filter is not sent: only the
  /// company narrowing, which decides which companies' orders are read at all.
  Future<Segmentation> customerSegments(Map<String, dynamic> query) async =>
      Segmentation.from(await _api.get('/customers/segments', query: query));

  /// What this customer actually takes, grouped by product — note ٣'s fourth view.
  ///
  /// `basis` decides which invoices are read: `all_time`, the whole trading history, or `period`,
  /// the range the page is filtered to. It is sent explicitly rather than left to the server's
  /// default, so the control on screen and the answer beneath it can never disagree about which
  /// of the two the reader is looking at — and the answer names the basis back, which is what the
  /// panel prints rather than the value it asked for.
  ///
  /// The range, currency and tax basis go too, because the server computes the value on them and
  /// a tab that quietly used a different basis from the tiles above it would be the one figure on
  /// the screen nobody could reconcile.
  Future<CustomerProducts> customerProducts(String id, Map<String, dynamic> query) async =>
      CustomerProducts.from(await _api.get('/customers/$id/products', query: query));

  /// Settlement history over every settled invoice in the mirror, not the selected period.
  Future<SlowPayers> paymentBehaviour(Map<String, dynamic> query) async =>
      SlowPayers.from(await _api.get('/customers/payment-behaviour', query: query));

  /// The id is the counterparty identity — `"<connectionId>:<odooId>"`: the same supplier
  /// must be one record whichever company bought from it, and an Odoo id alone is not an
  /// identity across two connected accounts.
  Future<Page<SupplierRow>> suppliers(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/suppliers', query: query), SupplierRow.from);

  Future<Map<String, dynamic>> supplier(String id, Map<String, dynamic> query) async =>
      (await _api.get('/suppliers/$id', query: query))['data'] as Map<String, dynamic>? ?? const {};

  Future<Page<PurchaseOrderRow>> purchaseOrders(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/purchase-orders', query: query), PurchaseOrderRow.from);

  Future<Map<String, dynamic>> purchaseOrder(int id) async =>
      (await _api.get('/purchase-orders/$id'))['data'] as Map<String, dynamic>? ?? const {};

  Future<Page<InvoiceRow>> invoices(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/invoices', query: query), InvoiceRow.from);

  Future<Map<String, dynamic>> invoice(int id) async =>
      (await _api.get('/invoices/$id'))['data'] as Map<String, dynamic>? ?? const {};

  /// Money that actually moved.
  ///
  /// The server excludes transfers between the business's own accounts by default and says
  /// so in `meta`; it also decides which directions this reader may see at all, so the
  /// phone sends no payment_type unless the reader picked one.
  Future<Page<PaymentRow>> payments(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/payments', query: query), PaymentRow.from);

  Future<Map<String, dynamic>> payment(int id) async =>
      (await _api.get('/payments/$id'))['data'] as Map<String, dynamic>? ?? const {};

  /// Deliveries, receipts and internal transfers.
  ///
  /// `date_basis` decides which of a picking's two dates a range filters against. It is sent
  /// explicitly rather than left to the server's default, so the screen and the answer can
  /// never disagree about which date the list is about.
  Future<Page<DeliveryRow>> deliveries(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/deliveries', query: query), DeliveryRow.from);

  Future<Map<String, dynamic>> delivery(int id) async =>
      (await _api.get('/deliveries/$id'))['data'] as Map<String, dynamic>? ?? const {};

  Future<Page<StockRow>> stock(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/inventory/balances', query: query), StockRow.from);

  /// Where each item's stock sits, and what it adds up to.
  ///
  /// The same table [stock] reads, at the grain the owner's question is asked at: one row per
  /// company and product, with the item's total and the warehouses beneath it. The breakdown
  /// for the whole page arrives in this one answer — the server aggregates the page's
  /// (company, product) pairs in a second statement rather than one per row — so opening a
  /// row on screen is not a request, and a reader can open five without the phone fetching
  /// five times.
  ///
  /// `meta` carries `figures`, `warehouses_in_scope` and the scope sentence; it is read off
  /// `Page.meta` by the screen rather than modelled here, because every one of those is a
  /// statement the screen repeats verbatim rather than a figure it computes.
  Future<Page<StockItem>> stockByItem(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/inventory/by-item', query: query), StockItem.from);

  /// Batches with an expiry date, soonest first by default.
  ///
  /// Not warehouse-scoped, and deliberately: an expiry belongs to the batch, not to the
  /// shelf it is standing on, and `/inventory/lots` has no warehouse to filter by. A
  /// picker here would show a selection the list had quietly ignored.
  Future<Page<LotRow>> lots(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/inventory/lots', query: query), LotRow.from);

  /// The warehouses that actually hold stock, for the filter. Not paginated.
  Future<List<WarehouseOption>> warehouses() async {
    final body = await _api.get('/inventory/warehouses');
    return ((body['data'] as List?) ?? const [])
        .whereType<Map>()
        .map((row) => WarehouseOption.from(row.cast<String, dynamic>()))
        .toList();
  }

  Future<Page<ProductRow>> products(Map<String, dynamic> query) async =>
      Page.from(await _api.get('/products', query: query), ProductRow.from);

  /// One product, with how it has sold over [query]'s period where the reader may see it.
  ///
  /// The period is the global filter's, so the figures here answer the same question the
  /// dashboard was asked; the server decides what a reader may see and prunes the block.
  Future<Map<String, dynamic>> product(int id, [Map<String, dynamic>? query]) async =>
      (await _api.get('/products/$id', query: query))['data'] as Map<String, dynamic>? ?? const {};

  /// One term, every kind of record this reader may open.
  ///
  /// The server decides which kinds those are and says which it skipped; the phone does not
  /// re-derive permissions, and it does not filter the answer either. Two characters is the
  /// server's floor, so the screen never sends fewer.
  Future<SearchAnswer> search(String term, {int perGroup = 5}) async =>
      SearchAnswer.from(await _api.get('/search', query: {'q': term, 'per_group': perGroup}));
}

/// What the reports screen reads in one call: the catalogue, the history, the retention.
typedef ExportCatalogue = ({
  List<ReportKind> reports,
  List<ExportRecord> recent,
  int retentionHours,
});

/// Targets: the owner's own goals, and the only place in the app that writes a business
/// figure anywhere.
///
/// It writes to Premier's own database and never to Odoo, which has no target to write to.
/// Viewing and setting are separate permissions on the server — `targets.view` and
/// `targets.manage` — so a manager can watch progress without being able to move the
/// goalposts, and this repository does not pretend otherwise: the write calls will be
/// refused for a reader who only has the first.
/// Dashboards somebody built for themselves — V3 §38.
///
/// Every call here sends identifiers and reads an answer. The layout this client PATCHes is
/// validated by the server against its own registries, and the answers it reads are resolved
/// against this reader's own companies and permissions on every render — so a dashboard a
/// colleague shared shows this reader their own figures, and refuses the rest in place.
class DashboardsRepository {
  DashboardsRepository(this._api);

  final ApiClient _api;

  Future<List<DashboardSummary>> list() async {
    final body = await _api.get('/dashboards');
    return ((body['data'] as List?) ?? const [])
        .whereType<Map>()
        .map((d) => DashboardSummary.from(d.cast<String, dynamic>()))
        .toList();
  }

  /// What a dashboard can be built out of, with `permitted` already decided per reader.
  Future<DashboardCatalogue> catalogue() async =>
      DashboardCatalogue.from(await _api.get('/dashboards/catalogue'));

  /// The stored layout — the question, never an answer.
  Future<List<Map<String, dynamic>>> layout(int id) async {
    final body = await _api.get('/dashboards/$id');
    return ((mapOf(body['data'])['widgets'] as List?) ?? const [])
        .whereType<Map>()
        .map((w) => w.cast<String, dynamic>())
        .toList();
  }

  /// The answers, one per widget, for the period and companies in [query].
  Future<RenderedDashboard> render(int id, Map<String, dynamic> query) async =>
      RenderedDashboard.from(await _api.get('/dashboards/$id/render', query: query));

  Future<DashboardSummary> create({
    required String name,
    String? nameAr,
    String? template,
    int? companyId,
  }) async {
    final body = await _api.post(
      '/dashboards',
      body: {
        'name': name,
        if (nameAr != null && nameAr.isNotEmpty) 'name_ar': nameAr,
        'template': ?template,
        'company_id': ?companyId,
      },
    );

    return DashboardSummary.from(mapOf(body['data']).cast<String, dynamic>());
  }

  /// Replaces the arrangement. The server re-validates every widget and drops anything it
  /// was not asked for, so this client never has to be the thing that keeps a layout safe.
  Future<void> rearrange(int id, List<Map<String, dynamic>> widgets) =>
      _api.patch('/dashboards/$id', body: {'widgets': widgets});

  Future<void> rename(int id, {required String name, String? nameAr}) => _api.patch(
    '/dashboards/$id',
    body: {'name': name, 'name_ar': (nameAr ?? '').isEmpty ? null : nameAr},
  );

  Future<void> share(int id, bool shared) =>
      _api.patch('/dashboards/$id', body: {'shared': shared});

  Future<DashboardSummary> duplicate(int id) async {
    final body = await _api.post('/dashboards/$id/duplicate');
    return DashboardSummary.from(mapOf(body['data']).cast<String, dynamic>());
  }

  Future<void> reset(int id) => _api.post('/dashboards/$id/reset');

  Future<void> makeDefault(int id) => _api.post('/dashboards/$id/default');

  Future<void> remove(int id) => _api.delete('/dashboards/$id');
}

class TargetsRepository {
  TargetsRepository(this._api);

  final ApiClient _api;

  Future<TargetsAnswer> list() async => TargetsAnswer.from(await _api.get('/targets'));

  /// The budgets this reader may see, with their periods and the years behind them.
  ///
  /// They are read here and set nowhere here, as on the web. The one for legal and compliance costs is
  /// set on the page of those costs ([ComplianceRepository.setBudget]).
  Future<BudgetBook> budgets(Map<String, dynamic> query) async =>
      BudgetBook.from(await _api.get('/budgets', query: query));

  /// A new target. The server snaps the start date to the real boundary of its period, so a
  /// target entered on the 14th still covers the whole month.
  Future<int> create({
    required int companyId,
    required String metric,
    required String periodType,
    required String periodStart,
    required String amount,
    required String currency,
    String? note,
  }) async {
    final body = await _api.post(
      '/targets',
      body: {
        'company_id': companyId,
        'metric': metric,
        'period_type': periodType,
        'period_start': periodStart,
        'target_amount': amount,
        'currency_code': currency,
        if (note != null && note.isNotEmpty) 'note': note,
      },
    );

    return (mapOf(body['data'])['id'] as int?) ?? 0;
  }

  /// The amount, the currency and the note. Not the metric and not the period: those two are
  /// what a target *is*, and the server refuses to change them for the same reason the form
  /// does not offer them.
  Future<void> update(int id, {required String amount, required String currency, String? note}) =>
      _api.patch(
        '/targets/$id',
        body: {
          'target_amount': amount,
          'currency_code': currency,
          'note': (note?.isEmpty ?? true) ? null : note,
        },
      );

  Future<void> remove(int id) => _api.delete('/targets/$id');
}

/// Reports: what may be run, running one, and the history of runs.
///
/// The file itself is not fetched here — [Downloads] does that, streaming it to disk. This
/// repository deals only in the records.
class ExportsRepository {
  ExportsRepository(this._api);

  final ApiClient _api;

  /// The catalogue this role may export, plus that person's recent runs.
  Future<ExportCatalogue> catalogue() async {
    final body = await _api.get('/exports');
    final data = mapOf(body['data']);
    final meta = mapOf(body['meta']);

    return (
      reports: ((data['reports'] as List?) ?? const [])
          .whereType<Map>()
          .map((r) => ReportKind.from(r.cast<String, dynamic>()))
          .toList(),
      recent: ((data['recent'] as List?) ?? const [])
          .whereType<Map>()
          .map((r) => ExportRecord.from(r.cast<String, dynamic>()))
          .toList(),
      retentionHours: meta['retention_hours'] as int? ?? 48,
    );
  }

  /// Runs a report. The server answers with the record, which may already be complete or
  /// still queued; the screen polls the history rather than assuming either.
  Future<ExportRecord> run({
    required String report,
    required String format,
    String? range,
    String? from,
    String? to,
    String? currency,
  }) async {
    final body = await _api.post(
      '/exports',
      body: {
        'report': report,
        'format': format,
        'range': ?range,
        'from': ?from,
        'to': ?to,
        'currency': ?currency,
      },
    );

    return ExportRecord.from(mapOf(body['data']));
  }

  /// Asks a report that is still being built to stop.
  ///
  /// The answer is the record, which still reads `queued` or `running` with
  /// `cancel_requested` set: the worker honours it at the next block of rows, because that is
  /// the only place a streaming aggregate can be interrupted without leaving a partial file.
  /// The screen keeps watching for the status to change rather than claiming it has.
  Future<ExportRecord> cancel(int id) async {
    final body = await _api.post('/exports/$id/cancel');

    return ExportRecord.from(mapOf(body['data']));
  }

  /// One run of this reader's own, for watching a queued report.
  Future<ExportRecord> show(int id) async {
    final body = await _api.get('/exports/$id');

    return ExportRecord.from(mapOf(body['data']));
  }

  /// Where a finished export's bytes are, as a path for [Downloads].
  static String downloadPath(ExportRecord export) => '/exports/download/${export.downloadToken}';
}

/// What the Reports Centre needs before it can offer anything.
typedef ReportsCatalogue = ({List<ReportCategory> categories, List<String> ranges});

/// The Reports Centre: the catalogue, running one, keeping a setup, and standing deliveries.
///
/// Nothing executable crosses this boundary in either direction. A run names a declared
/// report and sends overrides the report itself decides whether to honour; a saved setup is
/// the same configuration stored by version. The server resolves the report's permission on
/// every call, which is why a setup shared by a colleague can stop answering without this
/// screen knowing anything about roles.
class ReportsRepository {
  ReportsRepository(this._api);

  final ApiClient _api;

  /// Every report this reader may run, grouped, each saying whether its records were ever
  /// imported. A report the reader has no permission for is not in the answer at all.
  Future<ReportsCatalogue> catalogue(Map<String, dynamic> query) async {
    final body = await _api.get('/reports', query: query);
    final meta = mapOf(body['meta']);

    return (
      categories: ((body['data'] as List?) ?? const [])
          .whereType<Map>()
          .map((c) => ReportCategory.from(c.cast<String, dynamic>()))
          .toList(),
      ranges: ((meta['ranges'] as List?) ?? const []).map((r) => '$r').toList(),
    );
  }

  Future<ReportAnswer> run(String report, Map<String, dynamic> query) async =>
      ReportAnswer.from(await _api.get('/reports/$report', query: query));

  /// This reader's own setups, plus the ones colleagues shared. A setup naming a report
  /// this reader may not run is left out by the server.
  Future<List<SavedReportSetup>> saved() async {
    final body = await _api.get('/reports/saved');
    return ((body['data'] as List?) ?? const [])
        .whereType<Map>()
        .map((r) => SavedReportSetup.from(r.cast<String, dynamic>()))
        .toList();
  }

  Future<SavedReportSetup> save({
    required String name,
    String? description,
    bool shared = false,
    required Map<String, dynamic> definition,
  }) async {
    final body = await _api.post(
      '/reports/saved',
      body: {'name': name, 'description': ?description, 'shared': shared, ...definition},
    );

    return SavedReportSetup.from(mapOf(body['data']));
  }

  /// Runs a saved setup. The report's permission and each of its figures are resolved again
  /// for whoever opened it, so sharing shares the question and not the data behind it.
  Future<ReportAnswer> runSaved(int id, Map<String, dynamic> query) async =>
      ReportAnswer.from(await _api.get('/reports/saved/$id/run', query: query));

  Future<void> removeSaved(int id) => _api.delete('/reports/saved/$id');

  Future<List<ReportScheduleRow>> schedules() async {
    final body = await _api.get('/reports/schedules');
    return ((body['data'] as List?) ?? const [])
        .whereType<Map>()
        .map((r) => ReportScheduleRow.from(r.cast<String, dynamic>()))
        .toList();
  }

  Future<ReportScheduleRow> schedule({
    int? id,
    required String name,
    required String format,
    required String cadence,
    required int hour,
    int? weekday,
    int? dayOfMonth,
    bool enabled = true,
    required Map<String, dynamic> definition,
  }) async {
    final payload = {
      'name': name,
      'format': format,
      'cadence': cadence,
      'hour': hour,
      'weekday': ?weekday,
      'day_of_month': ?dayOfMonth,
      'enabled': enabled,
      ...definition,
    };

    final body = id == null
        ? await _api.post('/reports/schedules', body: payload)
        : await _api.put('/reports/schedules/$id', body: payload);

    return ReportScheduleRow.from(mapOf(body['data']));
  }

  Future<void> removeSchedule(int id) => _api.delete('/reports/schedules/$id');
}

/// Recurring revenue — V3 §17.
///
/// Five questions about one book of contracts: what it is worth now and how it got there
/// (movement), what it has been worth at every date somebody looked (series), what falls due
/// next (renewals), how long customers stay (cohorts), and whether any of it was observed at
/// all (history).
///
/// The last one is not a footnote. Odoo supplies the contracts; it does not supply their past.
/// Every other answer here therefore carries its own coverage, and a screen that printed a
/// figure without reading it would be publishing an assumption as a measurement.
/// The screens that answer "what should I do" rather than "what happened" — V3 §32–§36.
///
/// What they share: every figure is on a document that already exists, and anything that is
/// not says so. Cash flow keeps the owner's own assumptions on a chain of their own rather
/// than folding them into the ledger's answer, and a reorder recommendation travels with the
/// cover and the demand it was read from.
class PlanningRepository {
  PlanningRepository(this._api);

  final ApiClient _api;

  /// The cash timeline: what the books already commit to, period by period.
  ///
  /// `basis` is `confirmed` (an amount on a document, on the date the document says) or
  /// `expected` (the same amount on a date moved by how late this company's customers have
  /// actually paid). The amount is real either way; only the timing changes, and the
  /// statement says so in its own words.
  Future<CashStatement> cashFlow(
    Map<String, dynamic> query, {
    int horizon = 90,
    String? basis,
    String? scenario,
    String? grain,
    int? legalScenario,
  }) async => CashStatement.from(
    await _api.get(
      '/analytics/cash-flow',
      query: {
        ...query,
        'horizon': horizon,
        'basis': ?basis,
        'scenario': ?scenario,
        'grain': ?grain,
        // A plan of the compliance simulator, whose payments are laid beside the bills.
        'legal_scenario': ?legalScenario,
      },
    ),
  );

  /// The expense accounts Odoo gives no kind for, with what was said of each and what waits.
  Future<Map<String, dynamic>> accountKinds() => _api.get('/finance/account-kinds');

  /// Proposes one: `{account_id, kind, valid_from, valid_to, reason, evidence}`.
  Future<Map<String, dynamic>> proposeAccountKind(int company, Map<String, dynamic> said) =>
      _api.post('/finance/account-kinds/$company', body: said);

  /// `how` is `approved`, `refused` or `withdrawn`.
  Future<Map<String, dynamic>> answerAccountKind(
    int company,
    int id,
    String how, {
    String? note,
    String? seenDigest,
  }) => _api.post(
    '/finance/account-kinds/$company/$id/${switch (how) {
      'approved' => 'approval',
      'refused' => 'refusal',
      _ => 'withdrawal',
    }}',
    body: {'note': ?note, 'seen_digest': ?seenDigest},
  );

  /// What somebody expects to come in or to go out before any document shows it, with what became of
  /// each and what waits for an answer.
  Future<Map<String, dynamic>> plans() => _api.get('/analytics/cash-flow/assumptions');

  /// Enters one: `{company, direction, label, amount, amount_currency, expected_on, note, pays_for}`.
  Future<Map<String, dynamic>> plan(Map<String, dynamic> plan) =>
      _api.post('/analytics/cash-flow/assumptions', body: plan);

  /// `status` is `approved`, `rejected` or `withdrawn`. An answer to a request carries the fingerprint
  /// of what was read.
  Future<Map<String, dynamic>> decidePlan(
    int id, {
    required String status,
    String? note,
    String? seenDigest,
  }) => _api.patch(
    '/analytics/cash-flow/assumptions/$id',
    body: {'status': status, 'note': ?note, 'seen_digest': ?seenDigest},
  );

  /// What may be supposed, how far, and which levers this engine does not model at all.
  Future<LeverCatalogue> levers(Map<String, dynamic> query) async =>
      LeverCatalogue.from(await _api.get('/analytics/what-if/levers', query: query));

  /// Runs one simulation.
  ///
  /// [assumptions] is a list of `{lever, change_percent}`. The server refuses a price or
  /// discount assumption that arrives without a sales-volume one beside it — §36 will not
  /// suppose that customers buy the same amount at a different price unless somebody says so,
  /// and nought is a valid thing to say.
  Future<WhatIfResult> simulate(
    Map<String, dynamic> query,
    List<Map<String, String>> assumptions,
  ) async => WhatIfResult.from(
    await _api.post('/analytics/what-if', body: {...query, 'assumptions': assumptions}),
  );

  /// What is running down, how fast, and what would cover it. [product] is the one somebody came for,
  /// which need not be on the watch list.
  ///
  /// A watch list, not an order. Nothing in this repository writes to Odoo and nothing here
  /// creates a purchase order — V3 §36 forbids both, and the server enforces it.
  Future<ReorderList> reorder(Map<String, dynamic> query, {String? risk, int? product}) async =>
      ReorderList.from(
        await _api.get(
          '/analytics/reorder',
          query: {
            ...query,
            'risk': ?risk,
            if (product != null) 'products': [product],
          },
        ),
      );

  /// Files a decision about one product against the quantity that was seen, or answers one that waits.
  ///
  /// `against_quantity` is the figure that was on screen when they decided, sent as the
  /// decimal string it was printed from: the server compares it exactly, so a reader can be
  /// told later that the position moved since they decided rather than silently acting on a
  /// stale number. Nothing is ordered — this records what the owner chose, in Premier.
  ///
  /// The answer has `waiting` where somebody else has to approve it first.
  Future<Map<String, dynamic>> decideReorder({
    required int company,
    required int product,
    required String status,
    String? note,
    String? reference,
    String? againstQuantity,
    String? seenDigest,
  }) => _api.post(
    '/analytics/reorder/decisions',
    body: {
      'company': company,
      'product': product,
      'status': status,
      'note': ?note,
      'reference': ?reference,
      'against_quantity': ?againstQuantity,
      'seen_digest': ?seenDigest,
    },
  );
}

class SubscriptionsRepository {
  SubscriptionsRepository(this._api);

  final ApiClient _api;

  /// The recurring-revenue bridge over the period: opening, new, expansion, contraction,
  /// churn, closing.
  Future<SubscriptionMovement> movement(Map<String, dynamic> query) async {
    final body = await _api.get('/analytics/subscriptions/movement', query: query);
    return SubscriptionMovement.from(mapOf(body['data']));
  }

  /// The same observations as a line. `grain` buckets them; the server takes the last
  /// observation inside each bucket, because a bucket's figure is what the book was worth at
  /// the end of it.
  Future<SubscriptionSeries> series(Map<String, dynamic> query, {String grain = 'month'}) async {
    final body = await _api.get(
      '/analytics/subscriptions/series',
      query: {...query, 'grain': grain},
    );

    return SubscriptionSeries.from(mapOf(body['data']));
  }

  /// Contracts billing inside the forward window. This one needs no observed history: it
  /// reads the contract book Odoo supplies, so it answers on the first day of a mirror.
  Future<RenewalWindow> renewals(Map<String, dynamic> query, {int days = 30}) async {
    final body = await _api.get(
      '/analytics/subscriptions/renewals',
      query: {...query, 'days': days},
    );

    return RenewalWindow.from(mapOf(body['data']), meta: mapOrNull(body['meta']));
  }

  /// Cohort retention and subscription lifetime.
  Future<SubscriptionCohorts> cohorts(Map<String, dynamic> query, {int months = 6}) async {
    final body = await _api.get(
      '/analytics/subscriptions/cohorts',
      query: {...query, 'months': months},
    );

    return SubscriptionCohorts.from(mapOf(body['data']));
  }

  /// What each connection has observed, and whether it covers the period on screen.
  Future<SubscriptionHistory> history(Map<String, dynamic> query) async {
    final body = await _api.get('/analytics/subscriptions/coverage', query: query);
    return SubscriptionHistory.from(mapOf(body['data']), meta: mapOrNull(body['meta']));
  }
}

class NotificationsRepository {
  NotificationsRepository(this._api);

  final ApiClient _api;

  /// `unread_only`, which is what `NotificationController` reads. This sent `unread`, a
  /// parameter the endpoint does not know, so asking for the unread ones returned all of
  /// them.
  Future<Map<String, dynamic>> index({int page = 1, bool unreadOnly = false}) =>
      _api.get('/notifications', query: {'page': page, if (unreadOnly) 'unread_only': 1});

  /// One page of alerts, with the server's own total beside it.
  ///
  /// The screen asked for page one and nothing else, and read neither `meta.total` nor
  /// `meta.last_page`, so an owner with more than thirty alerts was shown thirty and told
  /// nothing was missing. The rows stay as the server's own maps: an alert is a sentence the
  /// server wrote in both languages plus a severity and a link, and there is nothing for a
  /// model to compute.
  Future<Page<Map<String, dynamic>>> page({int page = 1, bool unreadOnly = false}) async =>
      Page.from(await index(page: page, unreadOnly: unreadOnly), (row) => row);

  Future<void> markRead({List<int>? ids}) =>
      _api.post('/notifications/read', body: {if (ids != null) 'ids': ids else 'all': true});

  /// Every alert this reader may be sent, with their own rule for it and the ways it can arrive.
  Future<Map<String, dynamic>> rules() => _api.get('/notifications/rules');

  /// Keeps one alert as it is to be from now on, whole.
  Future<void> saveRule(Map<String, dynamic> rule) => _api.put('/notifications/rules', body: rule);

  /// Takes the matter of a notice on, for everybody who was told of it.
  Future<Map<String, dynamic>> takeOn(int id) async =>
      mapOf((await _api.post('/notifications/$id/acknowledge'))['data']);
}

/// Product brands: Premier's own grouping over the mirror.
///
/// Admin-prefixed on the server and gated by `products.manage_brands`, but it is not
/// administration in §46's sense — a brand is a fact about the business, which is why it is
/// on the handset at all.
class BrandsRepository {
  BrandsRepository(this._api);

  final ApiClient _api;

  Future<BrandBook> list() async => BrandBook.from(await _api.get('/admin/brands'));

  Future<int> create({required String name, String? nameAr, String? colour, int? sortOrder}) async {
    final body = await _api.post(
      '/admin/brands',
      body: {
        'name': name,
        if (nameAr != null && nameAr.isNotEmpty) 'name_ar': nameAr,
        if (colour != null && colour.isNotEmpty) 'color': colour,
        'sort_order': ?sortOrder,
      },
    );

    return (mapOf(body['data'])['id'] as num?)?.toInt() ?? 0;
  }

  /// Only the fields named are sent, because the server treats a missing key as "leave it".
  /// `nameAr` and `colour` are nullable *values* rather than absent ones — clearing a brand's
  /// Arabic name has to be expressible, and `null` is how the API spells it.
  Future<void> update(
    int id, {
    String? name,
    bool clearNameAr = false,
    String? nameAr,
    bool clearColour = false,
    String? colour,
    bool? isActive,
    int? sortOrder,
  }) async {
    final body = <String, dynamic>{'name': ?name, 'is_active': ?isActive, 'sort_order': ?sortOrder};
    // Written out rather than folded into the literal: `null` is a value the server acts on
    // here, so "clear the Arabic name" and "leave the Arabic name alone" cannot both be the
    // absence of a key.
    if (clearNameAr) {
      body['name_ar'] = null;
    } else if (nameAr != null) {
      body['name_ar'] = nameAr;
    }
    if (clearColour) {
      body['color'] = null;
    } else if (colour != null) {
      body['color'] = colour;
    }

    await _api.patch('/admin/brands/$id', body: body);
  }

  /// Refused with 422 `brand_in_use` when products carry it; the screen offers deactivation
  /// instead rather than reporting a failure, because that is the action the owner wanted.
  Future<void> remove(int id) async => _api.delete('/admin/brands/$id');

  Future<void> addRule(
    int brandId, {
    required String matchType,
    required String matchValue,
    int? accountId,
    String? matchField,
    int? priority,
  }) async {
    await _api.post(
      '/admin/brands/$brandId/mappings',
      body: {
        'match_type': matchType,
        'match_value': matchValue,
        'odoo_connection_id': ?accountId,
        if (matchField != null && matchField.isNotEmpty) 'match_field': matchField,
        'priority': ?priority,
      },
    );
  }

  Future<void> removeRule(int brandId, int ruleId) async =>
      _api.delete('/admin/brands/$brandId/mappings/$ruleId');
}

/// V3 §30's Data Quality Centre, read-only.
///
/// One method, one endpoint, and the whole report in one answer: the server evaluates every
/// condition in a single sweep and groups the findings by state, so there is nothing to page
/// through and nothing to ask twice. Opening it contacts Odoo not at all — the checks read the
/// mirror and what the synchronisation and the reconciliation already wrote down — which is
/// what makes a pull-to-refresh on this screen free.
///
/// The company scope is the one `?companies=` carries, resolved by the same middleware every
/// other screen goes through, so a reader is never shown a condition about a company they hold
/// nothing in. The window, the currency and the tax basis are NOT sent: a condition is a fact
/// about the mirror rather than about a period, and sending a range the endpoint ignores would
/// put a filter on screen that changes nothing.
/// The Legal & Compliance Center — V4 §3 and §4.
///
/// Only the company selection is sent, and that is not an omission. §4's figures are as-at-now by
/// definition: an obligation is overdue today or it is not. Passing the shared filter's period,
/// currency or tax basis would imply a period these figures do not have, and a reader who saw the
/// range pill above them would reasonably take the score for a score over that range.
class LegalRepository {
  LegalRepository(this._api, {this.requests = '/legal/approvals'});

  final ApiClient _api;

  /// Where a request is read and decided. A change of the tax settings has an address of its own, for
  /// whoever works with tax and not in this center.
  final String requests;

  /// §4's Control Tower: every figure, each in its own envelope with its own state.
  ///
  /// Nothing here is stored on the server — the figures are derived per request — so there is no
  /// "as at" to choose and the response carries the one it was computed at.
  Future<Map<String, dynamic>> controlTower({
    List<int> companies = const [],
    Map<String, String> view = const {},
  }) => _api.get(
    '/legal/control-tower',
    query: {...view, if (companies.isNotEmpty) 'companies': (companies.toList()..sort())},
  );

  /// The parts of one company's [amount] of the tower, and what each of them rests on.
  Future<Map<String, dynamic>> amountMadeOf(
    int entity,
    String amount, {
    Map<String, String> view = const {},
  }) => _api.get('/legal/entities/$entity/amounts/$amount', query: view);

  /// The same standing in a few lines, for the legal panel of a dashboard.
  Future<Map<String, dynamic>> controlTowerBrief({required List<int> companies}) =>
      _api.get('/legal/control-tower/brief', query: {'companies': companies});

  /// The legal entities of the companies chosen at the top, or the one with this number, which the
  /// server answers for whichever companies are chosen, or [every] one the reader may open.
  ///
  /// [search] is looked for in both names and in the registration number. [view] is the country and
  /// the legal form a list of them is narrowed to.
  Future<Map<String, dynamic>> entities({
    int? only,
    bool every = false,
    String search = '',
    Map<String, String> view = const {},
  }) => _api.get(
    '/legal/entities',
    query: {
      if (only != null) 'entities': [only],
      if (every) ...everyCompany,
      if (search.isNotEmpty) 'search': search,
      ...view,
    },
  );

  /// The parts of the center and what each needs from outside before it can be relied on.
  Future<Map<String, dynamic>> parts() => _api.get('/legal/modules');

  /// One entity's identity: §5's facts, registrations, establishments and ownership arithmetic.
  ///
  /// Sensitive facts come back masked rather than omitted for a reader without
  /// `legal.view_sensitive_parties` — a shareholder list that vanished would read as a company
  /// with no shareholders, which is a false fact about the company.
  Future<Map<String, dynamic>> entity(int entityId) => _api.get('/legal/entities/$entityId');

  /// Who opens one entity's records, and how each of them got in. For whoever may let people in.
  Future<Map<String, dynamic>> entityAccess(int entityId) =>
      _api.get('/legal/entities/$entityId/access');

  /// Lets one person in by name: this entity and no other, for a purpose, until a day.
  Future<Map<String, dynamic>> giveEntityAccess(
    int entityId, {
    required String signInName,
    required String kind,
    required String purpose,
    String? until,
  }) => _api.post(
    '/legal/entities/$entityId/access',
    body: {'sign_in_name': signInName, 'kind': kind, 'purpose': purpose, 'until': until},
  );

  Future<Map<String, dynamic>> endEntityAccess(
    int entityId,
    int grantId, {
    required String reason,
  }) => _api.post('/legal/entities/$entityId/access/$grantId/revocation', body: {'reason': reason});

  /// One entity's tax position over one filing period.
  ///
  /// `from` and `to` are required by the server and are not defaulted anywhere: the first thing
  /// anybody does with a tax figure is copy it onto a return, and a figure under a period nobody
  /// chose is the worst thing to copy. The company selection is **not** sent — which companies
  /// count is the server's answer and not the reader's, and only verified links count.
  Future<Map<String, dynamic>> taxPosition({
    required int entityId,
    required String from,
    required String to,
  }) => _api.get('/legal/entities/$entityId/tax-position', query: {'from': from, 'to': to});

  /// Withholding, payroll, customs and corporate income over the same filing period.
  ///
  /// A separate call from the sales tax because it answers a different kind of question: the sales
  /// tax has a figure Odoo posted to compare an estimate against and these have none. Every tax is
  /// present whether or not it can be measured.
  Future<Map<String, dynamic>> otherTaxes({
    required int entityId,
    required String from,
    required String to,
  }) => _api.get('/legal/entities/$entityId/other-taxes', query: {'from': from, 'to': to});

  /// The approval queue: what is waiting for a decision, and what was decided.
  ///
  /// Scoped by `ApprovalScope` on the server, which is three branches rather than one predicate,
  /// so a company-scoped request is in the queue only while its company is in the selection.
  Future<Map<String, dynamic>> approvals({String? status}) =>
      _api.get('/legal/approvals', query: {'status': ?status});

  Future<Map<String, dynamic>> approval(int id) => _api.get('$requests/$id');

  /// Decide. `seenDigest` is echoed back from what the screen rendered and is never read from the
  /// row: reading it from the row would compare the payload with itself and prove nothing.
  Future<Map<String, dynamic>> approveRequest(
    int id, {
    required String seenDigest,
    String? note,
    String? qualification,
  }) => _api.post(
    '$requests/$id/approval',
    body: {'seen_digest': seenDigest, 'note': ?note, 'qualification': ?qualification},
  );

  Future<Map<String, dynamic>> rejectRequest(int id, {required String seenDigest, String? note}) =>
      _api.post('$requests/$id/refusal', body: {'seen_digest': seenDigest, 'note': ?note});

  Future<Map<String, dynamic>> withdrawRequest(int id, {String? note}) =>
      _api.post('$requests/$id/withdrawal', body: {'note': ?note});

  /// Takes an approval back that was given and may still be undone.
  Future<Map<String, dynamic>> takeBackApproval(int id, {required String reason}) =>
      _api.post('$requests/$id/taking-back', body: {'reason': reason});

  /// Where one entity stands against each registration threshold in force, as at today.
  ///
  /// No period is sent. A threshold has none of its own: each rule states its window and the only
  /// question is *as at when*, which is now — the same reason the Control Tower takes none.
  Future<Map<String, dynamic>> thresholds({required int entityId}) =>
      _api.get('/legal/entities/$entityId/thresholds');

  /// When each of them is projected to be reached: an estimate, so a question of its own.
  Future<Map<String, dynamic>> thresholdForecast({required int entityId}) =>
      _api.get('/legal/entities/$entityId/thresholds/forecast');
}

/// What one legal entity is asked for, the registers that show it, and the checks it runs on itself:
/// everything under the center's two compliance pages.
///
/// The server decides what this reader may see of it and withholds the rest by name. Nothing here
/// sends anything outside: a notice is drafted, approved and then recorded as given by a person.
class ComplianceRepository {
  ComplianceRepository(this._api, this.entityId);

  final ApiClient _api;

  /// Null for the lists that are read over every company the reader may open: what is on a register,
  /// and what is asked. Everything else is of one.
  final int? entityId;

  String get _entity => '/legal/entities/${entityId!}';

  /// The areas of one workspace, `controls` or `technology`, and whether each of them applies. Over
  /// every company they are only named: whether one applies is a question about one company.
  Future<Map<String, dynamic>> areas(String workspace) => _api.get(
    '/legal/compliance-modules',
    query: {'legal_entity_id': ?entityId, 'workspace': workspace},
  );

  Future<Map<String, dynamic>> area(String key) => _api.get('$_entity/compliance-modules/$key');

  /// The areas of both workspaces this reader may open. One that is in both is one area.
  Future<List<Map<String, dynamic>>> openAreas() async {
    final halves = await Future.wait([areas('controls'), areas('technology')]);

    return {
      for (final half in halves)
        for (final area in listOf(mapOf(half['data'])['modules']).map(mapOf))
          if (area['permitted'] == true) area['key']: area,
    }.values.toList();
  }

  /// Every date somebody has to meet within [withinDays], and those already missed. [view] is the
  /// country and the activity a page is narrowed to.
  Future<Map<String, dynamic>> due({
    String? workspace,
    String? area,
    int withinDays = 90,
    Map<String, String> view = const {},
  }) => _api.get(
    '$_entity/compliance-due-items',
    query: {'within_days': withinDays, 'workspace': ?workspace, 'module': ?area, ...view},
  );

  // ─── What is asked ───

  /// What is asked. Of one company it is answered whole, and of every one [most] at a time.
  Future<Map<String, dynamic>> requirements({
    String? workspace,
    String? area,
    bool withEnded = false,
    String? status,
    int? most,
    Map<String, String> view = const {},
  }) => listOver(_api, entityId, 'compliance-requirements', {
    'workspace': ?workspace,
    'module': ?area,
    if (withEnded) 'include_retired': 1,
    'status': ?status,
    'per_page': ?most,
    ...view,
  });

  Future<Map<String, dynamic>> requirement(int id) =>
      _api.get('$_entity/compliance-requirements/$id');

  Future<Map<String, dynamic>> addRequirement(Map<String, dynamic> asked) =>
      _api.post('$_entity/compliance-requirements', body: asked);

  /// Works out again what the approved rules ask of this entity.
  Future<Map<String, dynamic>> askTheRules() =>
      _api.post('$_entity/compliance-requirements/derivation');

  Future<Map<String, dynamic>> reviseRequirement(int id, Map<String, dynamic> changed) =>
      _api.patch('$_entity/compliance-requirements/$id', body: changed);

  Future<Map<String, dynamic>> assess(int id, Map<String, dynamic> found) =>
      _api.post('$_entity/compliance-requirements/$id/assessments', body: found);

  Future<Map<String, dynamic>> linkControl(int id, int control) => _api.post(
    '$_entity/compliance-requirements/$id/controls',
    body: {'compliance_control_id': control},
  );

  Future<Map<String, dynamic>> unlinkControl(int id, int control) =>
      _api.delete('$_entity/compliance-requirements/$id/controls/$control');

  // ─── The registers ───

  /// The entries of one register. [status] is the state of an entry, and [chosen] what each of the
  /// register's own closed lists was answered with, by the key of its field.
  Future<Map<String, dynamic>> records(
    String kind, {
    String search = '',
    bool withEnded = false,
    String? status,
    Map<String, String> chosen = const {},
    int most = 25,
    Map<String, String> view = const {},
  }) => listOver(_api, entityId, 'compliance-records', {
    'kind': kind,
    if (search.isNotEmpty) 'search': search,
    if (withEnded) 'include_ended': 1,
    'status': ?status,
    for (final MapEntry(key: field, :value) in chosen.entries) 'filter[$field]': value,
    'per_page': most,
    ...view,
  });

  /// Whatever is on the registers of one area, for a form that chooses an entry.
  Future<Map<String, dynamic>> entriesOf(String? area) =>
      listOver(_api, entityId, 'compliance-records', {'module': ?area, 'per_page': 200});

  /// What an area is, its registers as they are declared, and how much each company has on them, for
  /// a page of every company.
  Future<Map<String, dynamic>> held(String area, [Map<String, String> view = const {}]) =>
      listOver(_api, entityId, 'compliance-records', {'module': area, 'per_page': 1, ...view});

  Future<Map<String, dynamic>> record(int id) => _api.get('$_entity/compliance-records/$id');

  Future<Map<String, dynamic>> addRecord(Map<String, dynamic> entry) =>
      _api.post('$_entity/compliance-records', body: entry);

  Future<Map<String, dynamic>> reviseRecord(int id, Map<String, dynamic> entry) =>
      _api.patch('$_entity/compliance-records/$id', body: entry);

  Future<Map<String, dynamic>> addVersion(int id, Map<String, dynamic> entry) =>
      _api.post('$_entity/compliance-records/$id/versions', body: entry);

  Future<Map<String, dynamic>> moveRecord(int id, String status) =>
      _api.patch('$_entity/compliance-records/$id/status', body: {'status': status});

  Future<Map<String, dynamic>> confirmRecord(int id) =>
      _api.post('$_entity/compliance-records/$id/confirmation');

  /// One thing read in its document: `{about, reading, outcome: 'taken' | 'left'}`, and for a clause
  /// what its own entry says.
  Future<Map<String, dynamic>> compareWithPaper(int id, Map<String, dynamic> compared) =>
      _api.post('$_entity/compliance-records/$id/readings', body: compared);

  /// What an entry of the register of contracts would begin with, from the paper of one.
  Future<Map<String, dynamic>> contractFrom(int document) =>
      _api.get('$_entity/documents/$document/contract-entry');

  Future<Map<String, dynamic>> askForDecision(int id, Map<String, dynamic> asked) =>
      _api.post('$_entity/compliance-records/$id/decision-request', body: asked);

  // ─── Notices, which nobody sends from here ───

  Future<Map<String, dynamic>> draftNotice(int record, Map<String, dynamic> draft) =>
      _api.post('$_entity/compliance-records/$record/notices', body: draft);

  Future<Map<String, dynamic>> reviseNotice(int id, Map<String, dynamic> draft) =>
      _api.patch('$_entity/compliance-notices/$id', body: draft);

  Future<Map<String, dynamic>> askForNoticeApproval(int id, Map<String, dynamic> asked) =>
      _api.post('$_entity/compliance-notices/$id/approval-request', body: asked);

  Future<Map<String, dynamic>> recordHandover(int id, Map<String, dynamic> given) =>
      _api.post('$_entity/compliance-notices/$id/handover', body: given);

  Future<Map<String, dynamic>> withdrawNotice(int id, Map<String, dynamic> why) =>
      _api.post('$_entity/compliance-notices/$id/withdrawal', body: why);

  // ─── Evidence and reviews, alike for an entry, a requirement and a step ───

  /// [subject] is `compliance-records/12`, `compliance-requirements/12` or a step of a run.
  Future<Map<String, dynamic>> attach(String subject, Map<String, dynamic> evidence) =>
      _api.post('$_entity/$subject/evidence', body: evidence);

  Future<Map<String, dynamic>> detach(String subject, int evidence) =>
      _api.delete('$_entity/$subject/evidence/$evidence');

  Future<Map<String, dynamic>> askForReview(String subject, Map<String, dynamic> asked) =>
      _api.post('$_entity/$subject/review-task', body: asked);

  // ─── Workflows ───

  Future<Map<String, dynamic>> workflows() => _api.get('$_entity/compliance-workflows');

  Future<Map<String, dynamic>> addWorkflow(Map<String, dynamic> workflow) =>
      _api.post('$_entity/compliance-workflows', body: workflow);

  Future<Map<String, dynamic>> reviseWorkflow(int id, Map<String, dynamic> workflow) =>
      _api.patch('$_entity/compliance-workflows/$id', body: workflow);

  Future<Map<String, dynamic>> workflowRun(int id) =>
      _api.get('$_entity/compliance-workflows/runs/$id');

  Future<Map<String, dynamic>> startRun(int workflow, Map<String, dynamic> about) =>
      _api.post('$_entity/compliance-workflows/$workflow/runs', body: about);

  Future<Map<String, dynamic>> stopRun(int id, Map<String, dynamic> why) =>
      _api.post('$_entity/compliance-workflows/runs/$id/stop', body: why);

  Future<Map<String, dynamic>> completeStep(int id, Map<String, dynamic> done) =>
      _api.post('$_entity/compliance-workflows/run-steps/$id/completion', body: done);

  // ─── Names compared with lists ───

  Future<Map<String, dynamic>> screenings() => _api.get('$_entity/sanctions-runs');

  Future<Map<String, dynamic>> screen(Map<String, dynamic> names) =>
      _api.post('$_entity/sanctions-runs', body: names);

  Future<Map<String, dynamic>> decideMatch(int id, Map<String, dynamic> decision) =>
      _api.patch('$_entity/sanctions-matches/$id', body: decision);

  /// Records the risk of a party somebody confirmed to be on a list, where none is open.
  Future<Map<String, dynamic>> riskOfMatch(int id, Map<String, dynamic> how) =>
      _api.post('$_entity/sanctions-matches/$id/risk', body: how);

  Future<Map<String, dynamic>> liftMatch(int id, Map<String, dynamic> why) =>
      _api.post('$_entity/sanctions-matches/$id/lifting', body: why);

  // ─── Controls ───

  Future<Map<String, dynamic>> controls() => _api.get('$_entity/internal-controls');

  Future<Map<String, dynamic>> addControl(Map<String, dynamic> control) =>
      _api.post('$_entity/internal-controls', body: control);

  Future<Map<String, dynamic>> reviseControl(int id, Map<String, dynamic> control) =>
      _api.patch('$_entity/internal-controls/$id', body: control);

  Future<Map<String, dynamic>> recordTest(int control, Map<String, dynamic> found) =>
      _api.post('$_entity/internal-controls/$control/tests', body: found);

  Future<Map<String, dynamic>> planRemedy(int exception, Map<String, dynamic> plan) =>
      _api.patch('$_entity/internal-controls/exceptions/$exception', body: plan);

  Future<Map<String, dynamic>> closeException(int exception, Map<String, dynamic> proof) =>
      _api.post('$_entity/internal-controls/exceptions/$exception/closure', body: proof);

  // ─── The other tools ───

  Future<Map<String, dynamic>> cases() => _api.get('$_entity/cases', query: {'open': 1});

  Future<Map<String, dynamic>> invoiceReadiness({required String from, required String to}) =>
      _api.get('$_entity/invoice-readiness', query: {'from': from, 'to': to});

  Future<Map<String, dynamic>> knowledge(String words) =>
      _api.get('$_entity/legal-knowledge', query: {'q': words});

  Future<Map<String, dynamic>> reports() => _api.get('$_entity/compliance-reports');

  /// One entity's reports are at its own address. Several are asked about together at another, by
  /// name.
  String _reportsOf(Map<String, dynamic> question) =>
      question['entities'] == null ? '$_entity/compliance-reports' : '/legal/compliance-reports';

  /// One report: [question] is `{columns, module, status, jurisdiction_id, entities}`, null where it
  /// was not narrowed.
  Future<Map<String, dynamic>> report(
    String dataset,
    Map<String, dynamic> question, {
    int most = 25,
  }) => _api.get(
    '${_reportsOf(question)}/$dataset',
    query: {for (final MapEntry(:key, :value) in question.entries) key: ?value, 'per_page': most},
  );

  /// The same question answered into a file, written by the server. Returns where to fetch it and
  /// what to call it, or null where it stopped or nobody waits for it any more.
  ///
  /// A long one is written by a worker. [watch] is then told how it stands each time that is asked,
  /// and says whether to go on asking.
  Future<({String path, String name})?> takeReport(
    String dataset,
    String format,
    Map<String, dynamic> question, {
    required bool Function(ExportRecord file) watch,
  }) async {
    final answer = await _api.post(
      '${_reportsOf(question)}/exports',
      body: {...question, 'dataset': dataset, 'format': format},
    );

    return _written(answer, dataset, format, watch);
  }

  /// Everything the registers rest on, as one package.
  Future<({String path, String name})?> takeEvidencePackage({
    required bool Function(ExportRecord file) watch,
  }) async => _written(
    await _api.post('$_entity/compliance-reports/evidence-package', body: const {}),
    'evidence-package',
    'zip',
    watch,
  );

  /// How often a file being written is asked after.
  static const _everySoOften = Duration(seconds: 3);

  Future<({String path, String name})?> _written(
    Map<String, dynamic> answer,
    String what,
    String format,
    bool Function(ExportRecord file) watch,
  ) async {
    var file = ExportRecord.from(mapOf(answer['data']));
    final waits = file.isRunning;

    while (file.isRunning) {
      if (!watch(file)) return null;
      await Future<void>.delayed(_everySoOften);
      file = await ExportsRepository(_api).show(file.id);
    }

    if (waits && (!watch(file) || file.downloadToken == null)) return null;

    if (file.downloadToken == null) {
      throw ApiException(status: 0, code: 'export_unfinished', message: file.status);
    }

    return (
      path: ExportsRepository.downloadPath(file),
      name: 'compliance-$what-${DateTime.now().toIso8601String().substring(0, 10)}.$format',
    );
  }

  /// Keeps a question under a name, and never its answer.
  Future<Map<String, dynamic>> keepReport(Map<String, dynamic> question) =>
      _api.post('$_entity/compliance-reports/saved', body: question);

  Future<Map<String, dynamic>> forgetReport(int id) =>
      _api.delete('$_entity/compliance-reports/saved/$id');

  Future<Map<String, dynamic>> costs() => _api.get('$_entity/legal-costs');

  Future<Map<String, dynamic>> costEntries({int most = 25}) =>
      _api.get('$_entity/legal-cost-entries', query: {'per_page': most});

  Future<Map<String, dynamic>> addCost(Map<String, dynamic> cost) =>
      _api.post('$_entity/legal-cost-entries', body: cost);

  Future<Map<String, dynamic>> reviseCost(int id, Map<String, dynamic> cost) =>
      _api.patch('$_entity/legal-cost-entries/$id', body: cost);

  Future<Map<String, dynamic>> removeCost(int id) => _api.delete('$_entity/legal-cost-entries/$id');

  /// What legal costs were meant to come to in a year, each set of books with what was spent of it.
  Future<Map<String, dynamic>> costBudget([int? year]) =>
      _api.get('$_entity/cost-budget', query: {'year': ?year});

  /// A budget belongs to one set of books, so each of these names whose it is. [at] is its number, or
  /// `plans/` and the number of a plan.
  Future<Map<String, dynamic>> setBudget(int company, Map<String, dynamic> budget) => _api.post(
    '/budgets',
    body: {
      ...budget,
      'company_id': company,
      'companies': [company],
    },
  );

  Future<Map<String, dynamic>> changeBudget(String at, int company, Map<String, dynamic> budget) =>
      _api.patch(
        '/budgets/$at',
        body: {
          ...budget,
          'companies': [company],
        },
      );

  Future<Map<String, dynamic>> removeBudget(String at, int company) => _api.delete(
    '/budgets/$at',
    body: {
      'companies': [company],
    },
  );

  // ─── What a form chooses from ───

  Future<Map<String, dynamic>> places() => _api.get('/legal/compliance-places');

  Future<Map<String, dynamic>> jurisdictions() => _api.get('/legal/jurisdictions');

  Future<List<Map<String, dynamic>>> people({String? area}) =>
      LegalChoices(_api).holders('compliance_review', entity: entityId, area: area);

  Future<Map<String, dynamic>> documents() => _api.get('$_entity/documents');

  Future<Map<String, dynamic>> document(int id) => _api.get('$_entity/documents/$id');

  Future<Map<String, dynamic>> duties() =>
      _api.get('/legal/obligations', query: {'legal_entity_id': entityId, 'per_page': 200});

  Future<Map<String, dynamic>> risks() => _api.get('$_entity/risks');
}

class QualityRepository {
  QualityRepository(this._api);

  final ApiClient _api;

  /// The full report. `connectionId` narrows it to one Odoo connection — §30's per-connection
  /// view — and is left out for the global one.
  Future<Map<String, dynamic>> report({List<int> companies = const [], int? connectionId}) =>
      _api.get(
        '/admin/data-quality',
        query: {
          if (companies.isNotEmpty) 'companies': (companies.toList()..sort()),
          'connection_id': ?connectionId,
        },
      );

  /// Has the checks that go through every record run now. One turn at a time: asked while one is under way,
  /// the server starts no second and says so.
  Future<void> again() => _api.post('/admin/data-quality/again');
}

/// The Integration Center: the connected Odoo accounts, read and only read.
///
/// Note 5 asks for several Odoo accounts, organised. The server has supported several all
/// along; what this handset had was nothing at all — no file under `mobile/lib` administered a
/// connection, so there was nowhere on the phone that named an account.
///
/// ## Why there is no write in here
///
/// Two separate reasons, and both of them are the reason rather than an oversight:
///
///  1. **Odoo stays read-only.** Nothing this platform does writes to Odoo, and nothing here
///     could begin to. Every method below reads the local mirror and the connection row; none
///     of them even causes an outbound request to the owner's server. The one route that does
///     — `POST /admin/odoo/{id}/test` — is deliberately absent, because a handset in a pocket
///     should not be what sends a credential to a third party.
///  2. **A handset is not where a third party's credential is first installed.** Every act
///     that changes a connection sits behind `reauth` — `store`, `update`, `key.install`,
///     `key.clear`, `provider`, `host-approval`, `data.purge` and `destroy` all do.
///
///     That used to be the whole second reason: this app had no re-authentication flow, so a
///     403 `reauth_required` surfaced as a bare refusal with nothing to do about it, and
///     shipping a button that cannot work is worse than shipping none. **V4 added the flow**
///     — `ReauthSheet`, raised by `ApiClient` and cleared against this device's own token —
///     so that sentence is no longer true and this comment no longer rests on it.
///
///     The read-only decision stands on reason 1 alone, now stated as what it is: a
///     deliberate parity exception for source and credential administration, not a missing
///     mechanism. Installing an API key decides what this server may reach, and the screen
///     that does it belongs at a desk. V4's own specification allows exactly this — sensitive
///     source administration may be web-only with the exception written down — and
///     `docs/v3/FEATURE_PARITY_MATRIX.md` is where it is written down.
///
///     What belongs on a phone is the answer to "what is connected, what does each account
///     hold, and whose key is about to expire", which is what this reads.
///
/// Each method takes the account it is for. There is no default and no constant: the defect
/// note 5 records is a screen that addressed connection `1` by a literal and so could not see
/// a second account, and a repository with a default argument is the same defect one layer
/// down. `test/odoo_accounts_test.dart` reads this file's source to assert no digit is
/// interpolated into any of these paths.
/// The people who can sign in, and the acts that change what they reach.
///
/// ## Why this exists now and not before
///
/// Note ٤ asked for colleagues' accounts created without an e-mail address, with a password
/// the owner types and hands over. The server has supported it since that note was answered
/// and the web screen does it; the handset had nothing, because every act here sits behind
/// `reauth` — the password typed again inside a short window — and this app had no way to
/// clear that window. [ReauthSheet] is that way. Nothing below asks for the gate to be
/// lifted: a 403 `reauth_required` is raised as a password prompt by `ApiClient`, and the
/// request is sent again only after the server confirms.
///
/// ## What a handset may and may not do here
///
/// Everything the web screen does, with one exception noted on [setPassword]. The read is
/// deliberately not behind `reauth` on the server either — an administrator checking what a
/// colleague can see should not pay a password for the answer, and the acts that change it
/// already do.
class UserAdminRepository {
  UserAdminRepository(this._api);

  final ApiClient _api;

  /// Everyone, with the roles, companies and password policy a form needs.
  ///
  /// [includeDeactivated] sends **both** spellings. The server reads `with_deleted` and the
  /// web client has always sent `include_deactivated`; nothing failed loudly, the list simply
  /// never showed a deactivated account and the "restore" action rendered for one could not
  /// be reached from the list that rendered it. Sending both is what works against a server
  /// of either vintage, and it is what the server itself now accepts.
  Future<UserDirectory> directory({bool includeDeactivated = false, String? search}) async =>
      UserDirectory.from(
        await _api.get(
          '/admin/users',
          query: {
            if (includeDeactivated) 'with_deleted': 1,
            if (includeDeactivated) 'include_deactivated': 1,
            'search': ?search,
          },
        ),
      );

  /// What one person may actually do, role and overrides resolved together.
  ///
  /// A read, so it costs no password. This is the answer to "can they see the margin?", and
  /// making an administrator re-authenticate to look it up would push them towards guessing.
  Future<Map<String, dynamic>> effectivePermissions(int userId) =>
      _api.get('/admin/users/$userId/permissions');

  /// Who holds each permission that only an owner gives, which is who may say yes where two people
  /// are asked for.
  Future<Map<String, dynamic>> whoDecides() => _api.get('/admin/users/who-decides');

  /// What one person was given for named companies only, and what this reader may still give them.
  Future<Map<String, dynamic>> companyPermissions(int userId) =>
      _api.get('/admin/users/$userId/company-permissions');

  /// Gives one permission for the companies in [grant] and for no other. Behind `reauth`.
  Future<bool> giveForCompanies(int userId, Map<String, dynamic> grant) async {
    await _api.post('/admin/users/$userId/company-permissions', body: grant);

    return true;
  }

  /// Ends one of them, for good. Behind `reauth`.
  Future<bool> takeBackForCompany(int userId, int grant, String reason) async {
    await _api.post(
      '/admin/users/$userId/company-permissions/$grant/revocation',
      body: {'reason': reason},
    );

    return true;
  }

  /// Creates an account. Behind `reauth`.
  ///
  /// [password] is required and never generated here. The server stopped choosing one
  /// deliberately: an account whose password is something the owner never saw cannot be
  /// handed over, and an account may have no e-mail address, so there is no reset link to
  /// fall back on. The owner types what he is going to say out loud.
  ///
  /// [mustChangePassword] defaults off for the same reason. Forcing a change hands the
  /// account to the colleague and takes it from the owner in the same breath, and with no
  /// mailbox there is no way back but setting the password again.
  Future<AdminUser> create({
    required String name,
    String? username,
    String? email,
    required String password,
    required int roleId,
    required List<int> companyIds,
    bool mustChangePassword = false,
    String? locale,
    String? timezone,
    String? reportingCurrency,
    List<PermissionOverride> permissionOverrides = const [],
  }) async {
    final body = await _api.post(
      '/admin/users',
      body: {
        'name': name,
        'username': ?username,
        'email': ?email,
        'password': password,
        'role_id': roleId,
        'company_ids': companyIds,
        'must_change_password': mustChangePassword,
        'locale': ?locale,
        'timezone': ?timezone,
        'reporting_currency': ?reportingCurrency,
        if (permissionOverrides.isNotEmpty)
          'permission_overrides': permissionOverrides.map((o) => o.toJson()).toList(),
      },
    );

    return AdminUser.from(mapOf(body['data']));
  }

  /// Changes an account. Behind `reauth`.
  ///
  /// Only the fields given are sent: every rule on the server is `sometimes`, so an omitted
  /// field is left alone rather than cleared. Sending `null` for `email` **does** clear it,
  /// which is a legitimate act — hence [clearEmail], which says so explicitly rather than
  /// leaving a caller to guess what a null means.
  Future<AdminUser> update(
    int userId, {
    String? name,
    String? username,
    String? email,
    bool clearEmail = false,
    int? roleId,
    bool? isActive,
    List<int>? companyIds,
    String? locale,
    String? timezone,
    String? reportingCurrency,
    bool? forcePasswordChange,
    List<PermissionOverride>? permissionOverrides,
  }) async {
    final body = await _api.patch(
      '/admin/users/$userId',
      body: {
        'name': ?name,
        'username': ?username,
        if (clearEmail) 'email': null else 'email': ?email,
        'role_id': ?roleId,
        'is_active': ?isActive,
        'company_ids': ?companyIds,
        'locale': ?locale,
        'timezone': ?timezone,
        'reporting_currency': ?reportingCurrency,
        'force_password_change': ?forcePasswordChange,
        if (permissionOverrides != null)
          'permission_overrides': permissionOverrides.map((o) => o.toJson()).toList(),
      },
    );

    return AdminUser.from(mapOf(body['data']));
  }

  /// Sets somebody's password for them, because there is nobody else who can. Behind
  /// `reauth`.
  ///
  /// An account may have no e-mail address, so there is no reset link and no mailbox to send
  /// one to. This is the whole answer to "they forgot it". It signs out every session the
  /// account holds — the old password may be what somebody else is using — and the response
  /// says how many went, which the screen reports rather than swallowing.
  Future<int> setPassword(
    int userId, {
    required String password,
    bool mustChangePassword = false,
  }) async {
    final body = await _api.put(
      '/admin/users/$userId/password',
      body: {'password': password, 'must_change_password': mustChangePassword},
    );

    return int.tryParse('${mapOf(body['data'])['sessions_revoked'] ?? ''}') ?? 0;
  }

  /// Switches an account off. Behind `reauth`.
  ///
  /// The row is kept so the audit trail still names who did what, which is why the list can
  /// offer to restore it. Nothing here deletes a person.
  Future<void> deactivate(int userId) => _api.delete('/admin/users/$userId');

  /// Switches a deactivated account back on. Behind `reauth`.
  /// The password it comes back with, which the server says this once.
  Future<String> restore(int userId) async {
    final body = await _api.post('/admin/users/$userId/restore');

    return '${mapOf(body['meta'])['temporary_password'] ?? ''}';
  }
}

/// The platform's own fault store — V4-OPS.
///
/// Reads this platform's store rather than a provider's API, so the handset answers when monitoring
/// is off, was never configured, or the fault predates it. Nothing here configures a provider or
/// touches a key: a handset is not where a credential is first typed, which is the same decision
/// [OdooAdminRepository] records for an Odoo key one class down.
///
/// Triage IS offered, and that is the deliberate exception. A fault is acknowledged while somebody
/// is standing in a warehouse being told their screen is broken, and making them wait until they
/// are at a desk is how a live problem goes unacknowledged for a day. It changes a state and a note
/// and nothing else.
class PlatformErrorRepository {
  PlatformErrorRepository(this._api);

  final ApiClient _api;

  /// The faults, newest first. `state` defaults server-side to the open-ish set, because a list
  /// whose first screen is last year is a list nobody opens twice.
  Future<PlatformErrorList> list({String? state, String? surface, String? search}) async =>
      PlatformErrorList.from(
        await _api.get(
          '/admin/errors',
          query: <String, dynamic>{
            if (state != null && state.isNotEmpty) 'state': state,
            if (surface != null && surface.isNotEmpty) 'surface': surface,
            if (search != null && search.isNotEmpty) 'search': search,
          },
        ),
      );

  /// One fault, with its most recent occurrences and the trace through this application's frames.
  Future<PlatformErrorGroup> one(int group) async =>
      PlatformErrorGroup.from(mapOf((await _api.get('/admin/errors/$group'))['data']));

  /// Move a fault's state.
  ///
  /// The server refuses `ignored` without a written reason — it is the one move that stops a live
  /// problem appearing on the screen meant to show live problems — so the caller asks for one
  /// first rather than discovering the refusal.
  Future<PlatformErrorGroup> triage(int group, String state, {String? note}) async =>
      PlatformErrorGroup.from(
        mapOf(
          (await _api.put(
            '/admin/errors/$group/state',
            body: <String, dynamic>{
              'state': state,
              if (note != null && note.isNotEmpty) 'note': note,
            },
          ))['data'],
        ),
      );
}

class OdooAdminRepository {
  OdooAdminRepository(this._api);

  final ApiClient _api;

  /// Every connected account, with its own companies, its own key and its own health.
  Future<List<OdooAccount>> accounts() async => OdooAccount.listFrom(await _api.get('/admin/odoo'));

  /// What one account holds locally — the numbers behind the removal guard.
  Future<AccountDataInventory> inventory(int accountId) async =>
      AccountDataInventory.from(await _api.get('/admin/odoo/$accountId/data'));

  /// Which Odoo models this account's integration user can actually read.
  ///
  /// A property of that account's credentials and that database's installed modules, so it is
  /// re-read whenever the chosen account changes and never carried across from the previous
  /// one. Showing the previous answer under this account's name would be a claim about a
  /// different database.
  Future<Map<String, dynamic>> capabilities(int accountId) =>
      _api.get('/admin/odoo/$accountId/capabilities');

  /// Why this account is not synchronising, from the server's record alone.
  ///
  /// The handset showed a count of errors and nothing else, which is the shape of the owner's own
  /// report: thirty data sets failed and the screen said *thirty*. This is the one call that
  /// answers what is wrong, and it contacts no Odoo host to do it — the one thing an account in
  /// that state cannot do is answer a request.
  Future<Map<String, dynamic>> diagnostics(int accountId) =>
      _api.get('/admin/odoo/$accountId/diagnostics');
}
